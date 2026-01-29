<?php
// src/App/Repository/CompanyRepository.php
declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Repository d’accès aux données "entreprises".
 *
 * Rôle principal :
 * - centraliser toutes les requêtes liées aux entreprises, typologies et contacts,
 * - exposer un API orienté "use case" (findGeocodedCompanies, findRecentCompanies, etc.),
 * - éviter de disperser du SQL brut dans les contrôleurs / services.
 *
 * Remarque :
 * - ce repository est volontairement "fin" : il renvoie des tableaux associatifs,
 *   pas d’objets métiers. La logique de transformation reste dans les services
 *   consommateurs (ex. HomeService).
 */
final class CompanyRepository
{
    /**
     * Injection de la connexion PDO.
     *
     * On ne gère pas la durée de vie de PDO ici (singleton assuré par Database),
     * le repository se contente de l’utiliser.
     */
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Retourne la liste des typologies, triées par nom.
     *
     * Utilisé principalement pour alimenter les listes déroulantes (select).
     * La méthode est volontairement simple : aucune pagination, l’ensemble est
     * chargé en mémoire (OK vu le faible volume attendu).
     *
     * @return array<int, array<string,mixed>> Chaque ligne contient typo_id, typo_name.
     */
    public function getAllTypologies(): array
    {
        $sql = "SELECT typo_id, typo_name FROM typologies ORDER BY typo_name";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retourne la liste des maisons mères ordonnées par nom.
     *
     * @return array<int,array{parent_id:int,parent_name:string}>
     */
    public function getAllParentCompanies(): array
    {
        $sql = "SELECT parent_id, parent_name FROM parent_companies ORDER BY parent_name";
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retourne la liste des maisons mères sous forme de simples libellés.
     *
     * Compatibilité : certaines vues attendent encore la clé c_parent_name,
     * on alias donc parent_name pour éviter des refontes massives immédiates.
     *
     * @return array<int,array{c_parent_name:string}>
     */
    public function getDistinctParentNames(): array
    {
        $sql = "
            SELECT parent_name AS c_parent_name
            FROM parent_companies
            WHERE parent_name IS NOT NULL AND parent_name <> ''
            ORDER BY parent_name
        ";

        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retourne les entreprises géocodées, filtrées pour l’affichage sur la carte.
     *
     * Les filtres sont appliqués sur le typologie, le département, la ville
     * et la recherche texte normalisée.
     *
     * - $filterTypology : peut être un id numérique ou un nom exact de typologie ;
     * - $filterDept   : code département (préfixe du code postal) ;
     * - $filterCity   : nom de ville exact ;
     * - $filterParent : id de maison mère ou mot-clé "none" ;
     * - $searchNorm   : version normalisée (UPPER) du texte saisi ;
     * - $searchRaw    : texte brut, utilisé pour tester un début de code postal.
     *
     * @return array<int, array<string,mixed>> Lignes prêtes à être transformées
     *                                          en marqueurs Leaflet côté JS.
     */
    public function findGeocodedCompanies(
        ?string $filterTypology,
        ?string $filterDept,
        ?string $filterCity,
        ?string $filterParent,
        ?string $searchNorm,
        ?string $searchRaw
    ): array {
        $sql = "
            SELECT 
                c.c_id,
                c.c_name,
                c.c_adress,
                c.c_city,
                c.c_postal_code,
                c.c_latitude,
                c.c_longitude,
                c.c_phone,
                c.c_email,
                c.c_website,
                c.c_notes,
                -- nouveaux champs métiers
                c.c_activity,
                pc.parent_id,
                COALESCE(pc.parent_name, c.c_parent_name) AS parent_name,
                c.c_commercials,
                c.c_reverse_rate,
                c.c_is_managed,
                c.c_nb_spots,
                -- typologie
                s.typo_id  AS typology_id,
                s.typo_name AS typology_name
            FROM companies c
            LEFT JOIN typologies s ON s.typo_id = c.fk_typologie_id
            LEFT JOIN parent_companies pc ON pc.parent_id = c.fk_parent_id
            WHERE c.c_latitude IS NOT NULL 
              AND c.c_longitude IS NOT NULL
        ";
        $params = [];

        // Filtre typologie : soit par id, soit par nom de typologie
        if ($filterTypology !== null && $filterTypology !== '') {
            if (\ctype_digit($filterTypology)) {
                $sql .= " AND c.fk_typologie_id = :typology_id";
                $params[':typology_id'] = (int) $filterTypology;
            } else {
                $sql .= " AND s.typo_name = :typology_name";
                $params[':typology_name'] = $filterTypology;
            }
        }

        // Filtre département : préfixe sur le code postal (ex: "69%")
        if ($filterDept !== null && $filterDept !== '') {
            $sql .= " AND c.c_postal_code LIKE :dept";
            $params[':dept'] = $filterDept . '%';
        }

        // Filtre ville : égalité stricte sur le nom de ville (côté SQL)
        if ($filterCity !== null && $filterCity !== '') {
            $sql .= " AND c.c_city = :city";
            $params[':city'] = $filterCity;
        }

        if ($filterParent !== null && $filterParent !== '') {
            if ($filterParent === 'none') {
                $sql .= " AND c.fk_parent_id IS NULL";
            } elseif (\ctype_digit($filterParent)) {
                $sql .= " AND c.fk_parent_id = :parent_id";
                $params[':parent_id'] = (int)$filterParent;
            } else {
                $sql .= " AND COALESCE(pc.parent_name, c.c_parent_name) = :parent_name";
                $params[':parent_name'] = $filterParent;
            }
        }

        // Filtre texte : recherche sur nom, ville, typologie, et code postal
        if ($searchNorm !== null && $searchNorm !== '') {
            $like = '%' . $searchNorm . '%';
            $params[':q_like'] = $like;
            $params[':qcp']    = ($searchRaw ?? '') . '%';
            $params[':q_phone_raw'] = '%' . ($searchRaw ?? '') . '%';

            $sql .= "
                AND (
                        UPPER(c.c_name) LIKE :q_like
                    OR  UPPER(c.c_city) LIKE :q_like
                    OR  UPPER(s.typo_name) LIKE :q_like
                    OR  UPPER(COALESCE(pc.parent_name, c.c_parent_name)) LIKE :q_like
                    OR  UPPER(c.c_activity) LIKE :q_like
                    OR  UPPER(c.c_adress) LIKE :q_like
                    OR  UPPER(c.c_notes) LIKE :q_like
                    OR  UPPER(c.c_commercials) LIKE :q_like
                    OR  UPPER(c.c_email) LIKE :q_like
                    OR  UPPER(c.c_website) LIKE :q_like
                    OR  c.c_phone LIKE :q_phone_raw
                    OR  c.c_postal_code LIKE :qcp
                    OR EXISTS (
                        SELECT 1
                        FROM contacts ct
                        WHERE ct.fk_c_id = c.c_id
                          AND (
                                UPPER(ct.co_full_name) LIKE :q_like
                             OR UPPER(ct.co_email) LIKE :q_like
                             OR ct.co_phone LIKE :q_phone_raw
                          )
                    )
                )
            ";
        }

        // Tri par nom pour une lecture cohérente et stable côté front
        $sql .= " ORDER BY c.c_name";

        $stm = $this->pdo->prepare($sql);
        $stm->execute($params);

        return $stm->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retourne les contacts, groupés par entreprise.
     *
     * Tableau indexé par fk_c_id, chaque entrée contenant la liste
     * des contacts de l’entreprise.
     *
     * @return array<int, array<int, array{name:string,phone:?string,email:?string}>>
     *         ex: [ 42 => [ ['name' => 'X', 'phone' => '...', 'email' => '...'], ... ], ... ]
     */
    public function getContactsGroupedByCompany(): array
    {
        $sql = "
            SELECT fk_c_id, co_full_name AS name, co_phone AS phone, co_email AS email
            FROM contacts
            ORDER BY co_full_name
        ";
        $stmt = $this->pdo->query($sql);

        $out = [];
        foreach ($stmt as $ct) {
            $cid = (int) $ct['fk_c_id'];
            // On agrège les contacts dans un tableau par entreprise
            $out[$cid][] = [
                'name'  => $ct['name'],
                'phone' => $ct['phone'],
                'email' => $ct['email'],
            ];
        }

        return $out;
    }

    /**
     * Retourne le nombre total d’entreprises.
     *
     * Méthode utilitaire utilisée pour des indicateurs globaux
     * (ex. compteur sur la page d’accueil).
     */
    public function countAllCompanies(): int
    {
        return (int) $this->pdo
            ->query("SELECT COUNT(*) FROM companies")
            ->fetchColumn();
    }

    /**
     * Retourne les dernières entreprises ajoutées, triées par id décroissant.
     *
     * @param int $limit Nombre maximum de lignes à retourner (doit rester raisonnable
     *                   pour ne pas impacter les temps de réponse).
     *
     * @return array<int, array<string,mixed>>
     */
    public function findRecentCompanies(int $limit, int $offset = 0): array
    {
        $sql = "
            SELECT 
                c.c_id,
                c.c_name,
                c.c_city,
                c.c_postal_code,
                s.typo_name AS typology_name,
                pc.parent_name
            FROM companies c
            LEFT JOIN typologies s ON s.typo_id = c.fk_typologie_id
            LEFT JOIN parent_companies pc ON pc.parent_id = c.fk_parent_id
            ORDER BY c.c_id DESC
            LIMIT :lim OFFSET :off
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Liste distincte des valeurs de c_commercials non vides,
     * pour alimenter le menu déroulant / datalist dans le formulaire admin.
     *
     * @return array<int, array{c_commercials:string}>
     */
    public function getDistinctCommercials(): array
    {
        $sql = "
            SELECT DISTINCT c_commercials
            FROM companies
            WHERE c_commercials IS NOT NULL
              AND c_commercials <> ''
            ORDER BY c_commercials
        ";

        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
}
