<?php
// config/db.php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;

/**
 * Helper global pour lire une variable d'environnement.
 * Délègue à App\Core\Env::get().
 *
 * @param string $key     Nom de la variable d'environnement
 * @param mixed  $default Valeur de repli si la variable n'existe pas
 * @return mixed          Valeur trouvée ou $default
 *
 * Ce helper permet d'appeler env('KEY') partout dans le code sans
 * coupler directement les fichiers à la classe Env.
 */
if (!function_exists('env')) {
    function env(string $key, $default = null) {
        return Env::get($key, $default);
    }
}

/**
 * Helper global pour obtenir la connexion PDO.
 * Délègue à App\Core\Database::getConnection().
 *
 * @return PDO Connexion partagée à la base de données
 *
 * Centralise l'accès à PDO afin d'éviter les connexions multiples
 * et de garder un point d'entrée unique vers la couche Database.
 */
if (!function_exists('db')) {
    function db(): PDO {
        return Database::getConnection();
    }
}

/**
 * Variable globale $pdo conservée pour compatibilité
 * avec l'ancien code procédural.
 *
 * L'objectif est d'assurer une transition progressive : le nouveau
 * code devrait utiliser db() / Database, mais l'ancien code continue
 * de fonctionner tant qu'il s'appuie sur $GLOBALS['pdo'].
 */
if (!isset($GLOBALS['pdo']) || !($GLOBALS['pdo'] instanceof PDO)) {
    $GLOBALS['pdo'] = db();
}
