<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Companies;

use App\Controllers\Admin\AdminBaseController;
use App\Support\GeoClient;
use App\Support\PlainTextSanitizer;
use PDO;

abstract class CompaniesBaseController extends AdminBaseController
{
    use PlainTextSanitizer;

    protected function normCoord(mixed $v, string $axis): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $v = \str_replace(',', '.', (string)$v);
        if (!\is_numeric($v)) {
            return null;
        }
        $f = (float)$v;
        if ($axis === 'lat' && ($f < -90 || $f > 90)) {
            return null;
        }
        if ($axis === 'lng' && ($f < -180 || $f > 180)) {
            return null;
        }
        return $f;
    }

    protected function normalizeCompanyPayload(array $input): array
    {
        $address = $this->sanitizeCompanyField(\trim((string)($input['address'] ?? '')), 200);
        return [
            'name'        => $this->sanitizeCompanyField(\trim((string)($input['name'] ?? '')), 120),
            'address'     => GeoClient::normalizeFrenchStreet($address),
            'city'        => $this->sanitizeCompanyField(\trim((string)($input['city'] ?? '')), 80),
            'postal'      => GeoClient::normalizePostalCode($this->sanitizeCompanyField(\trim((string)($input['postal'] ?? '')), 6)),
            'typology_id' => (int)($input['typology_id'] ?? 0),
            'phone'       => $this->sanitizeCompanyField(\trim((string)($input['phone'] ?? '')), 30),
            'email'       => $this->sanitizeCompanyField(\trim((string)($input['email'] ?? '')), 120),
            'website'     => $this->sanitizeCompanyField(\trim((string)($input['website'] ?? '')), 150),
            'notes'       => $this->sanitizeCompanyField(\trim((string)($input['notes'] ?? '')), 1500, true),
            'activity'    => $this->sanitizeCompanyField(\trim((string)($input['activity'] ?? '')), 150),
            'parent_name' => $this->sanitizeCompanyField(\trim((string)($input['parent_name'] ?? '')), 120),
            'commercials' => $this->sanitizeCompanyField(\trim((string)($input['commercials'] ?? '')), 200),
            'reverse_rate'=> $this->normalizeReverseRate($input['reverse_rate'] ?? ''),
            'is_managed'  => isset($input['is_managed']) && (string)$input['is_managed'] !== '0' ? 1 : 0,
            'nb_spots'    => $this->normalizeSpots($input['nb_spots'] ?? 0),
        ];
    }

    protected function normalizeContactPayload(array $input): array
    {
        return [
            'name'  => $this->sanitizeCompanyField(\trim((string)($input['contact_name'] ?? '')), 120),
            'email' => $this->sanitizeCompanyField(\trim((string)($input['contact_email'] ?? '')), 120),
            'phone' => $this->sanitizeCompanyField(\trim((string)($input['contact_phone'] ?? '')), 30),
        ];
    }

    protected function validateCompanyPayload(array $payload, PDO $pdo): ?string
    {
        if ($payload['name'] === '' || $payload['address'] === '' || $payload['city'] === '' || $payload['postal'] === '' || $payload['typology_id'] === 0) {
            return 'Nom, adresse, ville, code postal et typologie sont obligatoires.';
        }
        if (!$this->isValidCompanyName($payload['name'])) {
            return 'Nom d’entreprise invalide (2-120 caractères).';
        }
        if (!$this->isValidAddress($payload['address'])) {
            return 'Adresse invalide.';
        }
        if (!$this->isValidCity($payload['city'])) {
            return 'Ville invalide.';
        }
        if (!$this->isValidPostal($payload['postal'])) {
            return 'Code postal invalide (5 chiffres).';
        }
        if (!$this->typologyExists($pdo, $payload['typology_id'])) {
            return 'Typologie introuvable.';
        }
        if ($payload['phone'] !== '' && !$this->isValidPhoneNumber($payload['phone'])) {
            return 'Téléphone invalide.';
        }
        if ($payload['email'] !== '' && !$this->isValidEmail($payload['email'])) {
            return 'Email principal invalide.';
        }
        if ($payload['website'] !== '' && !$this->isValidUrl($payload['website'])) {
            return 'Site web invalide.';
        }
        if ($payload['activity'] !== '' && mb_strlen($payload['activity']) > 150) {
            return 'Champ activité trop long.';
        }
        if ($payload['parent_name'] !== '' && mb_strlen($payload['parent_name']) > 120) {
            return 'Maison mère trop longue.';
        }
        if ($payload['commercials'] !== '' && mb_strlen($payload['commercials']) > 200) {
            return 'Libellé commerciaux trop long.';
        }
        if ($payload['reverse_rate'] !== null && ($payload['reverse_rate'] < 0 || $payload['reverse_rate'] > 100)) {
            return 'Taux de reversement invalide (0-100).';
        }
        if ($payload['notes'] !== '' && mb_strlen($payload['notes']) > 1500) {
            return 'Notes trop longues (max 1500 caractères).';
        }
        return null;
    }

    protected function resolveParentCompany(PDO $pdo, ?string $rawName): array
    {
        if ($rawName === null) {
            return [null, null];
        }
        $name = \trim($rawName);
        if ($name === '') {
            return [null, null];
        }

        $stmt = $pdo->prepare("
            SELECT parent_id, parent_name
            FROM parent_companies
            WHERE LOWER(parent_name) = LOWER(:name)
            LIMIT 1
        ");
        $stmt->execute([':name' => $name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return [(int)$row['parent_id'], (string)$row['parent_name']];
        }

        $ins = $pdo->prepare("INSERT INTO parent_companies (parent_name) VALUES (:name)");
        $ins->execute([':name' => $name]);

        return [(int)$pdo->lastInsertId(), $name];
    }

    protected function redirectWithFilters(string $fallbackUrl, ?string $returnTo = null): void
    {
        $target = $returnTo ?: $fallbackUrl;
        \header('Location: ' . $target);
        exit;
    }

    protected function isValidCompanyName(string $value): bool
    {
        return (bool)\preg_match('/^[\\p{L}\\p{N} .\'&,-]{2,120}$/u', $value);
    }

    protected function isValidAddress(string $value): bool
    {
        return $value !== '' && mb_strlen($value) <= 150;
    }

    protected function isValidCity(string $value): bool
    {
        return (bool)\preg_match('/^[\\p{L} \'-]{2,80}$/u', $value);
    }

    protected function isValidPostal(string $value): bool
    {
        return \preg_match('/^\\d{5}$/', $value) === 1;
    }

    protected function isValidPhoneNumber(string $value): bool
    {
        return \preg_match('/^[0-9 +().-]{6,20}$/', $value) === 1;
    }

    protected function isValidEmail(string $value): bool
    {
        return \filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    protected function isValidUrl(string $value): bool
    {
        return \filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    protected function typologyExists(PDO $pdo, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        $stmt = $pdo->prepare("SELECT 1 FROM typologies WHERE typo_id = ? LIMIT 1");
        $stmt->execute([$id]);
        return (bool)$stmt->fetchColumn();
    }

    protected function validateContactsInput(array $rows): ?string
    {
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $error = $this->validateContactPayload(
                \trim((string)($row['name'] ?? '')),
                \trim((string)($row['email'] ?? '')),
                \trim((string)($row['phone'] ?? ''))
            );
            if ($error !== null) {
                return $error;
            }
        }
        return null;
    }

    protected function validateContactPayload(string $name, string $email, string $phone): ?string
    {
        if ($name !== '' && mb_strlen($name) > 120) {
            return "Nom du contact trop long.";
        }
        if ($email !== '' && !$this->isValidEmail($email)) {
            return "Email du contact invalide.";
        }
        if ($phone !== '' && !$this->isValidPhoneNumber($phone)) {
            return "Téléphone du contact invalide.";
        }
        return null;
    }

    protected function sanitizeCompanyField(string $value, int $maxLength, bool $allowNewlines = false): string
    {
        return $this->sanitizePlainText($value, $maxLength, $allowNewlines);
    }

    protected function normalizeContactsPayload(array $payload): array
    {
        $contacts = $payload['contacts'] ?? [];
        return \is_array($contacts) ? $contacts : [];
    }

    protected function listUrl(): string
    {
        return $this->baseUrl() . '/index.php?route=/admin/companies';
    }

    private function normalizeReverseRate(string $value): ?float
    {
        $raw = \str_replace(',', '.', \trim($value));
        return ($raw !== '' && \is_numeric($raw)) ? (float)$raw : null;
    }

    private function normalizeSpots(mixed $value): int
    {
        $spots = (int)$value;
        return $spots < 0 ? 0 : $spots;
    }
}
