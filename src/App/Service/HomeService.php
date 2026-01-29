<?php
// src/App/Service/HomeService.php
declare(strict_types=1);

namespace App\Service;

use App\Repository\CompanyRepository;

/**
 * Service chargé d’agréger les données nécessaires à la page d’accueil.
 *
 * Rôle :
 * - servir de façade entre le contrôleur Home et la couche Repository ;
 * - encapsuler la logique de préparation des données pour la carte et les listes ;
 * - éviter que le contrôleur ne manipule directement la structure des tableaux.
 */
final class HomeService
{
    /**
     * Injection du repository d’entreprises.
     * On garde la dépendance minimale : tout passe par CompanyRepository.
     */
    public function __construct(private CompanyRepository $companyRepo)
    {
    }

    /**
     * Construit l’ensemble des données nécessaires à la vue Home
     * (listes, compteurs, dernières entreprises).
     *
     * @param string|null $filterTypology Identifiant ou libellé de typologie
     * @param string|null $filterDept   Code département (2 chiffres)
     * @param string|null $filterCity   Ville choisie dans la liste
     * @param string|null $filterParent Maison mère (id numérique ou mot-clé "none")
     * @param string      $searchQ      Chaîne de recherche libre
     * @param int         $recentLimit  Nombre d’entreprises récentes à renvoyer
     *
     * @return array{
     *   typologies:       array<int,array<string,mixed>>,
     *   companies:     array<int,array<string,mixed>>,
     *   totalAll:      int,
     *   totalGeocoded: int,
     *   recent:        array<int,array<string,mixed>>
     * }
     */
    public function buildHomeData(
        ?string $filterTypology,
        ?string $filterDept,
        ?string $filterCity,
        ?string $filterParent,
        string $searchQ,
        int $recentLimit,
        int $recentPage
    ): array {
        // Normalisation de la recherche en majuscules pour les comparaisons case-insensitive côté SQL
        $searchNorm = $searchQ !== '' ? \strtoupper($searchQ) : '';

        // Liste complète des typologies (pour le filtre dropdown)
        $typologies        = $this->companyRepo->getAllTypologies();

        // Entreprises géocodées compatibles avec les filtres saisies (typology/dept/city/search)
        $companiesRaw   = $this->companyRepo->findGeocodedCompanies(
            $filterTypology,
            $filterDept,
            $filterCity,
            $filterParent,
            $searchNorm,
            $searchQ
        );

        // Contacts groupés par entreprise (jointure logique faite côté PHP)
        $contactsByComp = $this->companyRepo->getContactsGroupedByCompany();

        // Compteur global d’entreprises (toutes, géocodées ou non)
        $totalAll       = $this->companyRepo->countAllCompanies();

        // Nombre d’entreprises géocodées après application des filtres
        $totalGeocoded  = \count($companiesRaw);

        // Dernières entreprises créées (liste pour le tableau "Dernières entreprises")
        $offset = max(0, ($recentPage - 1) * $recentLimit);
        $recent         = $this->companyRepo->findRecentCompanies($recentLimit, $offset);

        // Adaptation du format brut en structure directement consommable par le JS (HOME_DATA)
        $companies = $this->prepareCompaniesForMap($companiesRaw, $contactsByComp);

        // Le contrôleur Home utilise directement ce tableau comme "view model"
        return [
            'typologies'       => $typologies,
            'companies'     => $companies,
            'totalAll'      => $totalAll,
            'totalGeocoded' => $totalGeocoded,
            'recent'        => $recent,
        ];
    }

    /**
     * Normalise les données entreprises pour l’injection dans le JS (HOME_DATA)
     * : coordonnées, URL, typologie, contacts associés, etc.
     *
     * On fait ici la "translation" entre le modèle base de données
     * (noms de colonnes SQL) et un format plus simple côté front.
     *
     * @param array<int,array<string,mixed>> $companiesRaw
     * @param array<int,array<int,array{name:string,phone:?string,email:?string>>> $contactsByCompany
     *
     * @return array<int,array<string,mixed>>
     */
    private function prepareCompaniesForMap(array $companiesRaw, array $contactsByCompany): array
    {
        // Tableau final qui sera injecté dans HOME_DATA
        $out = [];

        foreach ($companiesRaw as $c) {
            // Normalisation des coordonnées (string → float, gestion des virgules)
            $lat = $this->normalizeCoord($c['c_latitude'] ?? null);
            $lng = $this->normalizeCoord($c['c_longitude'] ?? null);

            // Sécurise les bornes des coordonnées
            // (évite d’envoyer des valeurs aberrantes à Leaflet)
            if ($lat !== null && ($lat < -90 || $lat > 90)) {
                $lat = null;
            }
            if ($lng !== null && ($lng < -180 || $lng > 180)) {
                $lng = null;
            }

            // Clé unique du tableau contactsByCompany
            $id = (int) $c['c_id'];

            // Structure normalisée côté front : noms courts, champs utiles uniquement
            $out[] = [
                'id'        => $id,
                'name'      => $c['c_name'],
                'addr'      => $c['c_adress'],
                'city'      => $c['c_city'],
                'cp'        => $c['c_postal_code'],
                'lat'       => $lat,
                'lng'       => $lng,
                'phone'     => $c['c_phone'],
                'email'     => $c['c_email'],
                'website'   => $this->normalizeWebsite($c['c_website'] ?? null),
                'notes'     => $c['c_notes'],
                'typology'    => $c['typology_name'],
                // typology_id est gardé en string pour rester homogène avec les filtres GET
                'typology_id' => isset($c['typology_id']) ? (string) (int) $c['typology_id'] : null,
                'parent'     => $c['parent_name'] ?? null,
                'parent_id'  => isset($c['parent_id']) ? (int) $c['parent_id'] : null,
                // Liste des contacts associés, ou tableau vide si aucun
                'contacts'  => $contactsByCompany[$id] ?? [],
            ];
        }

        return $out;
    }

    /**
     * Normalise et valide l’URL de site web.
     * Préfixe en https:// si aucun schéma n’est présent, retourne null si invalide.
     *
     * Objectif : exposer au front une URL cliquable et sûre,
     * plutôt qu’une chaîne brute potentiellement mal formée.
     */
    private function normalizeWebsite(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $url = \trim($url);
        if ($url === '') {
            return null;
        }
        // Si aucun protocole n’est indiqué, on force https par défaut
        if (!\preg_match('~^https?://~i', $url)) {
            $url = 'https://' . \ltrim($url, '/');
        }
        // Si l’URL reste invalide après normalisation, on ne renvoie rien au front
        return \filter_var($url, \FILTER_VALIDATE_URL) ? $url : null;
    }

    /**
     * Convertit une valeur de coordonnée en float.
     * Accepte les chaînes avec virgule, retourne null si vide ou non numérique.
     *
     * @param mixed $value
     */
    private function normalizeCoord($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        // Remplacement des virgules (format FR) par des points pour cast en float
        $value = \str_replace(',', '.', (string) $value);
        if (!\is_numeric($value)) {
            return null;
        }
        return (float) $value;
    }
}
