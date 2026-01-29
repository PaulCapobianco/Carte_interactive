<?php
// src/App/Service/GeoService.php
declare(strict_types=1);

namespace App\Service;

use PDO;
use App\Support\Departments;

/**
 * Service d’accès aux données géographiques (départements, villes)
 * à partir des codes postaux présents dans la table companies.
 *
 * Rôle :
 * - centraliser toute la logique liée à la dérivation d’infos géographiques
 *   (départements, villes) depuis les données brutes des entreprises ;
 * - normaliser les codes départements (gestion métropole vs DOM/TOM) ;
 * - fournir des listes prêtes à consommer pour les filtres (select dans les vues).
 *
 * Remarque : ce service ne fait aucune logique métier liée aux typologies,
 * il exploite uniquement ce qui est stocké dans la table companies.
 */
final class GeoService
{
    /**
     * Connexion PDO injectée (permets de tester le service en isolation).
     */
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        // On dépend d’une connexion PDO existante, fournie par l’application.
        $this->pdo = $pdo;
    }

    /**
     * Retourne la liste des départements effectivement présents en base.
     *
     * On ne liste pas tous les départements théoriques, uniquement ceux
     * pour lesquels au moins une entreprise existe dans la table companies.
     *
     * Format de retour :
     * [
     *   ['code' => '13',  'label' => '13 - BOUCHES-DU-RHÔNE'],
     *   ['code' => '971', 'label' => '971 - GUADELOUPE'],
     *   ...
     * ]
     *
     * Points importants :
     * - les codes métropole sont calculés sur les 2 premiers chiffres ;
     * - les DOM/TOM (97x/98x) utilisent 3 chiffres (971, 972, 974, etc.) ;
     * - lorsqu’un DOM 97x/98x précis existe, on supprime l’entrée générique 97/98 ;
     * - les libellés sont résolus via App\Support\Departments::getLabel().
     */
    public function listDepartments(): array
    {
        // 1) Métropole : code sur les 2 premiers chiffres
        // On récupère les 2 premiers caractères du code postal, avec padding à gauche (LPAD) pour les codes 1…9.
        $sql = "
            SELECT DISTINCT LPAD(LEFT(c_postal_code, 2), 2, '0') AS dept
            FROM companies
            WHERE c_postal_code REGEXP '^[0-9]{2}'
            ORDER BY dept
        ";
        $codes = $this->pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);

        // 2) DOM/TOM : codes 97x / 98x sur 3 chiffres
        // Les départements d’outre-mer utilisent 3 chiffres en préfixe (ex. 971xx),
        // on les ajoute à la liste si absents.
        $sql2 = "
            SELECT DISTINCT LEFT(c_postal_code, 3) AS dept3
            FROM companies
            WHERE c_postal_code REGEXP '^(97|98)[0-9]{2}'
        ";
        foreach ($this->pdo->query($sql2)->fetchAll(PDO::FETCH_COLUMN) as $d3) {
            $d3 = (string) $d3;
            if (!\in_array($d3, $codes, true)) {
                $codes[] = $d3;
            }
        }

        // Tri naturel (gère correctement 2, 13, 130, etc.)
        // SORT_NATURAL évite d’avoir 10 avant 2 par exemple.
        \sort($codes, \SORT_NATURAL);

        // Si des DOM 97x/98x existent (971, 972, …),
        // on retire les entrées génériques "97" ou "98" qui seraient moins précises.
        $has97x = false;
        $has98x = false;
        foreach ($codes as $c) {
            if (\strncmp($c, '97', 2) === 0 && \strlen($c) === 3) {
                $has97x = true;
            }
            if (\strncmp($c, '98', 2) === 0 && \strlen($c) === 3) {
                $has98x = true;
            }
        }
        if ($has97x) {
            $codes = \array_values(\array_filter(
                $codes,
                static fn(string $c): bool => $c !== '97'
            ));
        }
        if ($has98x) {
            $codes = \array_values(\array_filter(
                $codes,
                static fn(string $c): bool => $c !== '98'
            ));
        }

        // Construction de la structure finale avec libellé "code - NOM DEPARTEMENT"
        $out = [];
        foreach ($codes as $d) {
            $d = (string) $d;
            // Departments::getLabel encapsule la correspondance code → libellé officiel.
            $name = Departments::getLabel($d);

            $label = $name !== null && $name !== ''
                ? $d . ' - ' . $name
                : $d; // fallback : si on ne trouve pas de nom, on renvoie au moins le code brut.

            $out[] = [
                'code'  => $d,
                'label' => $label,
            ];
        }

        return $out;
    }

    /**
     * Retourne la liste des villes distinctes en base, optionnellement filtrées.
     *
     * Les villes sont déduites de la table companies :
     * - on exclut les villes vides ;
     * - on peut restreindre par département, typologie et/ou recherche texte.
     *
     * @param string|null $dept     Code département ("13", "971", etc.)
     *                              - métropole : 2 chiffres, avec normalisation (01, 02, …) ;
     *                              - DOM/TOM : 3 chiffres (97x, 98x).
     * @param int|null    $typologyId ID de typologie (fk_typologie_id)
     * @param string|null $q        Filtre texte sur le nom d’entreprise (LIKE)
     *
     * @return string[]   Villes triées par nom (valeurs brutes de c.c_city)
     */
    public function listCities(?string $dept = null, ?int $typologyId = null, ?string $q = null): array
    {
        // Condition de base pour éviter un WHERE vide
        // On impose que la ville ne soit pas vide, ce qui protège la requête
        // si aucun autre filtre n’est fourni.
        $where  = ["c.c_city <> ''"];
        $params = [];

        // Filtre département :
        // - on gère les codes sur 1 chiffre en les normalisant (ex. "1" → "01") ;
        // - pour les DOM/TOM (3 chiffres) on matche les 3 premiers caractères ;
        // - pour les autres (métropole), on matche les 2 premiers caractères.
        if ($dept !== null && $dept !== '') {
            $d = (\ctype_digit($dept) && \strlen($dept) === 1) ? ('0' . $dept) : $dept;
            if (\strlen($d) === 3) {
                // DOM/TOM 97x/98x
                $where[]  = 'LEFT(c.c_postal_code, 3) = ?';
                $params[] = $d;
            } else {
                // Métropole (2 chiffres)
                $where[]  = 'LEFT(c.c_postal_code, 2) = ?';
                $params[] = \substr($d, 0, 2);
            }
        }

        // Filtre typologie (jointure implicite via fk_typologie_id, aucune jointure sur la table typologies ici)
        if ($typologyId !== null && $typologyId > 0) {
            $where[]  = 'c.fk_typologie_id = ?';
            $params[] = $typologyId;
        }

        // Filtre de recherche sur le nom d’entreprise (et non sur la ville)
        // Permet par exemple de ne proposer les villes que pour les entreprises
        // dont le nom matche la recherche en cours.
        if ($q !== null && $q !== '') {
            $where[]  = 'UPPER(c.c_name) LIKE UPPER(?)';
            $params[] = '%' . $q . '%';
        }

        // Construction de la requête finale :
        // - DISTINCT pour ne garder qu’une fois chaque ville ;
        // - ORDER BY pour récupérer une liste triée.
        $sql = "
            SELECT DISTINCT c.c_city
            FROM companies c
            WHERE " . \implode(' AND ', $where) . "
            ORDER BY c.c_city
        ";

        $st = $this->pdo->prepare($sql);
        $st->execute($params);

        /** @var string[] */
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }
}
