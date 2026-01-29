<?php
// config/geo.php
declare(strict_types=1);

use PDO;
use App\Support\Departments;

/**
 * Retourne la liste des départements présents en base (codes distincts).
 *
 * Format de retour :
 * [
 *   ['code' => '13',  'label' => '13 - BOUCHES-DU-RHÔNE'],
 *   ['code' => '971', 'label' => '971 - GUADELOUPE'],
 *   ...
 * ]
 *
 * La logique combine :
 * - les départements métropolitains (2 chiffres),
 * - les DOM/TOM (97x/98x sur 3 chiffres),
 * puis génère un libellé lisible à partir de la classe Departments.
 */
function geo_list_departments(PDO $pdo): array {
    // Départements métropolitains : extraction sur les 2 premiers chiffres du code postal
    $sql = "
        SELECT DISTINCT LPAD(LEFT(c_postal_code, 2), 2, '0') AS dept
        FROM companies
        WHERE c_postal_code REGEXP '^[0-9]{2}'
        ORDER BY dept
    ";
    // On récupère la liste des codes "bruts" (2 chiffres) présents en base
    $codes = $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);

    // Codes DOM-TOM (97x, 98x) sur 3 chiffres, ajoutés si absents de la liste
    $sql2 = "
        SELECT DISTINCT LEFT(c_postal_code, 3) AS dept3
        FROM companies
        WHERE c_postal_code REGEXP '^(97|98)[0-9]{2}'
    ";
    foreach ($pdo->query($sql2)->fetchAll(PDO::FETCH_COLUMN) as $d3) {
        $d3 = (string)$d3;
        // On s'assure de ne pas dupliquer les codes déjà présents
        if (!in_array($d3, $codes, true)) {
            $codes[] = $d3;
        }
    }

    // Tri naturel pour conserver un ordre logique (2 avant 10, 13 avant 130, etc.)
    sort($codes, SORT_NATURAL);

    // Si des codes détaillés 97x / 98x existent, on supprime les codes agrégés 97 / 98
    // (permet d'éviter le doublon entre un "macro-département" et ses subdivisions)
    $has97x = false;
    $has98x = false;
    foreach ($codes as $c) {
        if (strncmp($c, '97', 2) === 0 && strlen($c) === 3) {
            $has97x = true;
        }
        if (strncmp($c, '98', 2) === 0 && strlen($c) === 3) {
            $has98x = true;
        }
    }
    if ($has97x) {
        $codes = array_values(array_filter($codes, static fn(string $c) => $c !== '97'));
    }
    if ($has98x) {
        $codes = array_values(array_filter($codes, static fn(string $c) => $c !== '98'));
    }

    // Construction de la liste finale avec libellé lisible
    $out = [];
    foreach ($codes as $d) {
        $d = (string)$d;
        // Récupère le libellé officiel du département (si connu)
        $name = Departments::getLabel($d);
        $label = $name ? $d . ' - ' . $name : $d;

        $out[] = [
            'code'  => $d,     // Code de département (2 ou 3 chiffres)
            'label' => $label, // Libellé complet affichable dans un select
        ];
    }

    return $out;
}

/**
 * Retourne la liste des villes distinctes présentes en base, optionnellement filtrées.
 *
 * @param PDO         $pdo      Connexion PDO
 * @param string|null $dept     Code département ("13", "971", etc.)
 * @param int|null    $typologyId Identifiant de typologie
 * @param string|null $q        Filtre texte sur le nom d'entreprise
 *
 * @return string[] Liste de villes triées par ordre alphabétique
 *
 * Le but est de proposer des villes cohérentes avec les filtres actifs
 * (département, typologie, recherche texte) pour alimenter par exemple
 * une liste déroulante de villes disponibles.
 */
function geo_list_cities(PDO $pdo, ?string $dept = null, ?int $typologyId = null, ?string $q = null): array {
    // Initialise la clause WHERE avec une condition neutre pour éviter un WHERE vide
    // On exclut les noms de ville totalement vides
    $where  = ["c.c_city <> ''"];
    $params = [];

    // Filtre éventuel sur le département
    if ($dept !== null && $dept !== '') {
        // Normalisation : pour un département sur 1 chiffre, on préfixe avec un 0 (ex : "1" → "01")
        $d = (ctype_digit($dept) && strlen($dept) === 1) ? ('0' . $dept) : $dept;
        if (strlen($d) === 3) {
            // Département DOM/TOM (97x/98x) : filtrage sur les 3 premiers caractères du code postal
            $where[]  = 'LEFT(c.c_postal_code, 3) = ?';
            $params[] = $d;
        } else {
            // Métropole : filtrage sur les 2 premiers caractères du code postal
            $where[]  = 'LEFT(c.c_postal_code, 2) = ?';
            $params[] = substr($d, 0, 2);
        }
    }

    // Filtre éventuel sur le typologie d'activité
    if ($typologyId !== null && $typologyId > 0) {
        $where[]  = 'c.fk_typologie_id = ?';
        $params[] = $typologyId;
    }

    // Filtre texte sur le nom d'entreprise (recherche insensible à la casse)
    if ($q !== null && $q !== '') {
        $where[]  = 'UPPER(c.c_name) LIKE UPPER(?)';
        $params[] = '%' . $q . '%';
    }

    // Construction dynamique de la requête avec toutes les conditions accumulées
    $sql = "
        SELECT DISTINCT c.c_city
        FROM companies c
        WHERE " . implode(' AND ', $where) . "
        ORDER BY c.c_city
    ";

    // Utilisation d'une requête préparée pour sécuriser les paramètres dynamiques
    $st = $pdo->prepare($sql);
    $st->execute($params);

    /** @var string[] */
    return $st->fetchAll(PDO::FETCH_COLUMN);
}
