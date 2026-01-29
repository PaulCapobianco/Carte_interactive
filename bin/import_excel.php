#!/usr/bin/env php
<?php
declare(strict_types=1);

use App\Core\Database;
use App\Support\DataTransferLogger;
use App\Support\SecurityLog;
use PhpOffice\PhpSpreadsheet\IOFactory;

require __DIR__ . '/../vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This utility must be executed from the CLI.\n");
    exit(1);
}

$options = getopt('', [
    'file:',
    'truncate',
    'dry-run',
    'limit:',
    'token:',
    'help'
]);

if (isset($options['help']) || !isset($options['file'])) {
    echo "Importe les entreprises depuis un fichier Excel (.xls/.xlsx).\n\n";
    echo "Options :\n";
    echo "  --file=PATH      Fichier Excel à importer (obligatoire)\n";
    echo "  --truncate       Vide les tables companies/contacts/typologies avant import\n";
    echo "  --dry-run        Analyse sans écrire en base (utile pour vérifier)\n";
    echo "  --limit=N        Ne traite que les N premières lignes utiles\n";
    echo "  --token=XXX      Jeton requis si IMPORT_ACCESS_TOKEN est défini\n";
    echo "  --help           Affiche cette aide\n";
    exit(isset($options['help']) ? 0 : 1);
}

$filePath = (string) $options['file'];
if ($filePath === '' || !is_file($filePath)) {
    fwrite(STDERR, "Fichier introuvable : {$filePath}\n");
    exit(1);
}
$filePath = (string) realpath($filePath);
$truncate = array_key_exists('truncate', $options);
$dryRun   = array_key_exists('dry-run', $options);
$limit    = isset($options['limit']) ? max(1, (int) $options['limit']) : null;

$requiredToken = (string) getenv('IMPORT_ACCESS_TOKEN');
if ($requiredToken !== '') {
    $providedToken = isset($options['token']) ? (string) $options['token'] : '';
    if ($providedToken === '') {
        SecurityLog::write('IMPORT_DENIED', [
            'reason' => 'missing_token',
            'file'   => $filePath,
            'user'   => get_current_user(),
        ]);
        fwrite(STDERR, "Token obligatoire via --token=XXX\n");
        exit(1);
    }
    if (!hash_equals($requiredToken, $providedToken)) {
        SecurityLog::write('IMPORT_DENIED', [
            'reason' => 'invalid_token',
            'file'   => $filePath,
            'user'   => get_current_user(),
        ]);
        fwrite(STDERR, "Token invalide\n");
        exit(1);
    }
}

try {
    $spreadsheet = IOFactory::load($filePath);
} catch (Throwable $e) {
    fwrite(STDERR, "Impossible de lire le fichier Excel : {$e->getMessage()}\n");
    exit(1);
}

$sheetData = $spreadsheet->getSheet(0)->toArray(null, false, false, false);
if (!$sheetData) {
    fwrite(STDERR, "Le classeur ne contient aucune donnée exploitable.\n");
    exit(1);
}

$headerRow = array_shift($sheetData);
$headerMap = buildHeaderMap($headerRow ?? []);
if (!isset($headerMap['NOM'])) {
    fwrite(STDERR, "Colonne 'NOM' absente du fichier : impossible d'importer.\n");
    exit(1);
}

$stats = [
    'rows'      => 0,
    'inserted'  => 0,
    'updated'   => 0,
    'skipped'   => 0,
    'contacts'  => 0,
    'typologies'   => 0,
    'parents'   => 0,
];

SecurityLog::write('IMPORT_START', [
    'file'     => $filePath,
    'dry_run'  => $dryRun,
    'truncate' => $truncate,
    'limit'    => $limit,
    'user'     => get_current_user(),
]);

$pdo = Database::getConnection();
$typologyCache = loadExistingTypologies($pdo);
$parentCache   = loadExistingParentCompanies($pdo);

$insertCompanySql = 'INSERT INTO companies (
    c_name, fk_typologie_id, fk_parent_id, c_activity, c_parent_name, c_adress, c_city, c_postal_code,
    c_phone, c_email, c_commercials, c_reverse_rate, c_is_managed, c_nb_spots,
    c_website, c_latitude, c_longitude, c_notes
) VALUES (
    :c_name, :fk_typologie_id, :fk_parent_id, :c_activity, :c_parent_name, :c_adress, :c_city, :c_postal_code,
    :c_phone, :c_email, :c_commercials, :c_reverse_rate, :c_is_managed, :c_nb_spots,
    :c_website, :c_latitude, :c_longitude, :c_notes
)';

$updateCompanySql = 'UPDATE companies SET
    fk_typologie_id = :fk_typologie_id,
    fk_parent_id = :fk_parent_id,
    c_activity = :c_activity,
    c_parent_name = :c_parent_name,
    c_adress = :c_adress,
    c_city = :c_city,
    c_postal_code = :c_postal_code,
    c_phone = :c_phone,
    c_email = :c_email,
    c_commercials = :c_commercials,
    c_reverse_rate = :c_reverse_rate,
    c_is_managed = :c_is_managed,
    c_nb_spots = :c_nb_spots,
    c_website = :c_website,
    c_latitude = :c_latitude,
    c_longitude = :c_longitude,
    c_notes = :c_notes
  WHERE c_id = :c_id';

$findCompanyStmt = $pdo->prepare('SELECT c_id FROM companies WHERE c_name = :name AND (c_city <=> :city) AND (c_postal_code <=> :cp) LIMIT 1');
$insertCompanyStmt = $pdo->prepare($insertCompanySql);
$updateCompanyStmt = $pdo->prepare($updateCompanySql);
$deleteContactsStmt = $pdo->prepare('DELETE FROM contacts WHERE fk_c_id = :cid');
$insertContactStmt = $pdo->prepare('INSERT INTO contacts (fk_c_id, co_full_name, co_email, co_phone) VALUES (:cid, :name, :email, :phone)');

try {
    if (!$dryRun) {
        if ($truncate) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $pdo->exec('TRUNCATE TABLE contacts');
            $pdo->exec('TRUNCATE TABLE companies');
            $pdo->exec('TRUNCATE TABLE typologies');
            $pdo->exec('TRUNCATE TABLE parent_companies');
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            $typologyCache = [];
            $parentCache   = [];
        }
        $pdo->beginTransaction();
    }

    foreach ($sheetData as $rowIndex => $rowValues) {
        if ($limit !== null && $stats['rows'] >= $limit) {
            break;
        }
        $assoc = mapRowToAssoc($rowValues, $headerMap);
        if (rowIsEmpty($assoc)) {
            continue;
        }
        $stats['rows']++;

        $companyPayload = buildCompanyPayload($assoc);
        if ($companyPayload === null) {
            $stats['skipped']++;
            continue;
        }

        $typologyName = $companyPayload['_typology'] ?? null;
        unset($companyPayload['_typology']);
        $typologyId = $typologyName ? resolveTypologyId($typologyName, $pdo, $typologyCache, $dryRun, $stats) : null;
        $companyPayload['fk_typologie_id'] = $typologyId;
        [$parentId, $parentLabel] = resolveParentCompany($companyPayload['c_parent_name'] ?? null, $pdo, $parentCache, $dryRun, $stats);
        $companyPayload['fk_parent_id'] = $parentId;
        $companyPayload['c_parent_name'] = $parentLabel;

        $contactPayload = buildContactPayload($assoc);

        if ($dryRun) {
            continue;
        }

        $existingId = findCompanyId($findCompanyStmt, $companyPayload['c_name'], $companyPayload['c_city'], $companyPayload['c_postal_code']);
        if ($existingId !== null) {
            $companyPayload['c_id'] = $existingId;
            $updateCompanyStmt->execute($companyPayload);
            $companyId = $existingId;
            $stats['updated']++;
        } else {
            $insertCompanyStmt->execute($companyPayload);
            $companyId = (int) $pdo->lastInsertId();
            $stats['inserted']++;
        }

        if ($contactPayload !== null) {
            $deleteContactsStmt->execute([':cid' => $companyId]);
            $contactPayload[':cid'] = $companyId;
            $insertContactStmt->execute($contactPayload);
            $stats['contacts']++;
        }
    }

    if (!$dryRun && $pdo->inTransaction()) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if (!$dryRun && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Import interrompu : {$e->getMessage()}\n");
    exit(1);
}

if ($dryRun) {
    echo "Dry-run terminé (aucune écriture en base)." . PHP_EOL;
}

echo sprintf(
    "Lignes traitées: %d | insertions: %d | mises à jour: %d | ignorées: %d | contacts créés: %d | typologies créées: %d | maisons mères créées: %d\n",
    $stats['rows'],
    $stats['inserted'],
    $stats['updated'],
    $stats['skipped'],
    $stats['contacts'],
    $stats['typologies'],
    $stats['parents']
);

SecurityLog::write('IMPORT_DONE', [
    'file'    => $filePath,
    'dry_run' => $dryRun,
    'stats'   => $stats,
]);

DataTransferLogger::log('import_excel', null, $filePath, [
    'stats'       => $stats,
    'dry_run'     => $dryRun,
    'truncate'    => $truncate,
    'limit'       => $limit,
    'cli_user'    => get_current_user(),
]);

/**
 * Construit la table de correspondance colonne -> index.
 *
 * @param array<int, mixed> $headerRow
 * @return array<string, int>
 */
function buildHeaderMap(array $headerRow): array
{
    $map = [];
    foreach ($headerRow as $idx => $label) {
        $key = normalizeHeaderKey($label);
        if ($key !== '') {
            $map[$key] = (int) $idx;
        }
    }
    return $map;
}

/**
 * Normalise le nom d’une colonne (uppercase sans espaces).
 */
function normalizeHeaderKey($value): string
{
    $value = trim((string) ($value ?? ''));
    return $value === '' ? '' : mb_strtoupper($value);
}

/**
 * Convertit une ligne en tableau associatif colonne => valeur brute.
 *
 * @param array<int, mixed> $row
 * @param array<string, int> $headerMap
 * @return array<string, mixed>
 */
function mapRowToAssoc(array $row, array $headerMap): array
{
    $assoc = [];
    foreach ($headerMap as $column => $index) {
        $assoc[$column] = $row[$index] ?? null;
    }
    return $assoc;
}

/**
 * Détermine si la ligne est vide (aucune valeur pertinente).
 *
 * @param array<string, mixed> $row
 */
function rowIsEmpty(array $row): bool
{
    foreach ($row as $value) {
        if (normalizeScalar($value) !== null) {
            return false;
        }
    }
    return true;
}

/**
 * Construit le payload entreprise à partir des colonnes.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function buildCompanyPayload(array $row): ?array
{
    $name = normalizeScalar($row['NOM'] ?? null);
    if ($name === null) {
        return null;
    }

    $payload = [
        'c_name'        => $name,
        'fk_typologie_id'       => null,
        'c_activity'    => normalizeScalar($row['ACTIVITE'] ?? null),
        'c_parent_name' => normalizeScalar($row['MAISON_MERE'] ?? null),
        'c_adress'      => truncateString(normalizeScalar($row['ADRESSE'] ?? null), 255),
        'c_city'        => truncateString(normalizeScalar($row['VILLE'] ?? null), 120),
        'c_postal_code' => normalizePostalCode($row['CODE_POSTAL'] ?? null),
        'c_phone'       => truncateString(normalizeScalar($row['PHONE'] ?? null), 20),
        'c_email'       => truncateString(normalizeScalar($row['EMAIL'] ?? null), 100),
        'c_commercials' => truncateString(normalizeScalar($row['COMMERCIAUX'] ?? null), 255),
        'c_reverse_rate'=> normalizeDecimal($row['TAUX_REVERSEMENT'] ?? null),
        'c_is_managed'  => normalizeBoolean($row['CENTRE_EN_GESTION'] ?? null),
        'c_nb_spots'    => normalizeInteger($row['NB_EMPLACEMENTS'] ?? null),
        'c_website'     => normalizeScalar($row['SITE_INTERNET'] ?? null),
        'c_latitude'    => normalizeFloatValue($row['LATITUDE'] ?? null),
        'c_longitude'   => normalizeFloatValue($row['LONGITUDE'] ?? null),
        'c_notes'       => normalizeScalar($row['NOTES'] ?? null),
        '_typology'       => normalizeScalar($row['TYPE'] ?? null),
    ];

    return $payload;
}

/**
 * Construit le payload contact si au moins un champ est rempli.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>|null
 */
function buildContactPayload(array $row): ?array
{
    $name  = normalizeScalar($row['CONTACT_NOM'] ?? null);
    $email = normalizeScalar($row['CONTACT_EMAIL'] ?? null);
    $phone = truncateString(normalizeScalar($row['CONTACT_TELEPHONE'] ?? null), 30);

    if ($name === null && $email === null && $phone === null) {
        return null;
    }

    return [
        ':name'  => $name ?? 'Contact',
        ':email' => truncateString($email, 100),
        ':phone' => $phone,
    ];
}

/**
 * Normalise les champs texte (trim, conversion 'NULL' -> null).
 *
 * @param mixed $value
 */
function normalizeScalar($value): ?string
{
    if ($value === null) {
        return null;
    }
    if (is_numeric($value)) {
        $value = (string) $value;
    }
    $value = trim((string) $value);
    if ($value === '' || strtoupper($value) === 'NULL') {
        return null;
    }
    return $value;
}

/**
 * Limite la taille d’une chaîne.
 */
function truncateString(?string $value, int $maxLen): ?string
{
    if ($value === null) {
        return null;
    }
    if (mb_strlen($value) <= $maxLen) {
        return $value;
    }
    return mb_substr($value, 0, $maxLen);
}

/**
 * Convertit une valeur en booléen SQL (0/1).
 */
function normalizeBoolean($value): int
{
    if ($value === null || $value === '') {
        return 0;
    }
    if (is_numeric($value)) {
        return ((int) $value) > 0 ? 1 : 0;
    }
    $v = strtolower(trim((string) $value));
    return in_array($v, ['1', 'true', 'oui', 'yes', 'y', 'x'], true) ? 1 : 0;
}

/**
 * Convertit en entier positif ou null.
 */
function normalizeInteger($value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    if (is_numeric($value)) {
        return max(0, (int) round((float) $value));
    }
    $v = preg_replace('/[^0-9-]/', '', (string) $value);
    if ($v === '') {
        return null;
    }
    return max(0, (int) $v);
}

/**
 * Convertit en float (lat/lng, reverse rate).
 */
function normalizeFloatValue($value): ?float
{
    if ($value === null || $value === '') {
        return null;
    }
    if (is_numeric($value)) {
        return (float) $value;
    }
    $v = str_replace(',', '.', trim((string) $value));
    return is_numeric($v) ? (float) $v : null;
}

function normalizeDecimal($value): ?float
{
    $float = normalizeFloatValue($value);
    if ($float === null) {
        return null;
    }
    return round($float, 2);
}

function normalizePostalCode($value): ?string
{
    $value = normalizeScalar($value);
    if ($value === null) {
        return null;
    }
    $digits = preg_replace('/[^0-9]/', '', $value);
    if ($digits !== '') {
        if (strlen($digits) >= 5) {
            return substr($digits, 0, 5);
        }
        return str_pad($digits, 5, '0', STR_PAD_LEFT);
    }
    return truncateString($value, 10);
}

/**
 * Résout une typologie (création si nécessaire).
 *
 * @param array<string,int> $cache
 */
function resolveTypologyId(string $name, PDO $pdo, array &$cache, bool $dryRun, array &$stats): ?int
{
    $key = mb_strtolower($name);
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    if ($dryRun) {
        return null;
    }
    $stmt = $pdo->prepare('INSERT INTO typologies (typo_name) VALUES (:name)');
    $stmt->execute([':name' => $name]);
    $id = (int) $pdo->lastInsertId();
    $cache[$key] = $id;
    $stats['typologies']++;
    return $id;
}

/**
 * Charge l’ensemble des typologies existants.
 *
 * @return array<string,int>
 */
function loadExistingTypologies(PDO $pdo): array
{
    $rows = $pdo->query('SELECT typo_id, typo_name FROM typologies')->fetchAll(PDO::FETCH_ASSOC);
    $cache = [];
    foreach ($rows as $row) {
        $cache[mb_strtolower((string) $row['typo_name'])] = (int) $row['typo_id'];
    }
    return $cache;
}

function findCompanyId(PDOStatement $stmt, string $name, ?string $city, ?string $postal): ?int
{
    $stmt->execute([
        ':name' => $name,
        ':city' => $city,
        ':cp'   => $postal,
    ]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int) $id : null;
}

/**
 * Résout ou crée une maison mère et retourne son id + libellé.
 *
 * @param array<string,array{id:int,name:string}> $cache
 * @return array{0:?int,1:?string}
 */
function resolveParentCompany(?string $name, PDO $pdo, array &$cache, bool $dryRun, array &$stats): array
{
    if ($name === null) {
        return [null, null];
    }
    $trimmed = trim((string) $name);
    if ($trimmed === '') {
        return [null, null];
    }
    $key = normalizeParentKey($trimmed);
    if (isset($cache[$key])) {
        $row = $cache[$key];
        return [(int) $row['id'], (string) $row['name']];
    }
    if ($dryRun) {
        return [null, $trimmed];
    }
    $stmt = $pdo->prepare('INSERT INTO parent_companies (parent_name) VALUES (:name)');
    $stmt->execute([':name' => $trimmed]);
    $id = (int) $pdo->lastInsertId();
    $cache[$key] = ['id' => $id, 'name' => $trimmed];
    $stats['parents']++;
    return [$id, $trimmed];
}

/**
 * Charge toutes les maisons mères existantes dans un cache clé-insensible.
 *
 * @return array<string,array{id:int,name:string}>
 */
function loadExistingParentCompanies(PDO $pdo): array
{
    $rows = $pdo->query('SELECT parent_id, parent_name FROM parent_companies')->fetchAll(PDO::FETCH_ASSOC);
    $cache = [];
    foreach ($rows as $row) {
        $name = (string) ($row['parent_name'] ?? '');
        if ($name === '') {
            continue;
        }
        $cache[normalizeParentKey($name)] = [
            'id'   => (int) $row['parent_id'],
            'name' => $name,
        ];
    }
    return $cache;
}

function normalizeParentKey(string $name): string
{
    return mb_strtolower(trim($name));
}
