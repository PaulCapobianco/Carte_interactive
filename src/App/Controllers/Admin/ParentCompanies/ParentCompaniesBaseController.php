<?php
declare(strict_types=1);

namespace App\Controllers\Admin\ParentCompanies;

use App\Controllers\Admin\AdminBaseController;
use App\Repository\ParentCompanyRepository;
use App\Security\Auth;
use App\Support\Flash;
use App\Support\PlainTextSanitizer;

abstract class ParentCompaniesBaseController extends AdminBaseController
{
    use PlainTextSanitizer;

    protected function repo(): ParentCompanyRepository
    {
        return new ParentCompanyRepository($this->pdo());
    }

    protected function listUrl(): string
    {
        return $this->baseUrl() . '/index.php?route=/admin/parent-companies';
    }

    protected function redirectToList(string $suffix = ''): void
    {
        \header('Location: ' . $this->listUrl() . $suffix);
        exit;
    }

    protected function sanitizeParentField($value, int $maxLength, bool $allowNewlines = false): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = $this->sanitizePlainText((string)$value, $maxLength, $allowNewlines);
        return $clean === '' ? null : $clean;
    }

    protected function extractParentPayload(array $src): array
    {
        return [
            'parent_name' => $this->sanitizeParentField($src['parent_name'] ?? null, 120),
            'address'     => $this->sanitizeParentField($src['address'] ?? null, 150),
            'city'        => $this->sanitizeParentField($src['city'] ?? null, 80),
            'postal_code' => $this->sanitizeParentField($src['postal_code'] ?? null, 6),
            'phone'       => $this->sanitizeParentField($src['phone'] ?? null, 30),
            'email'       => $this->sanitizeParentField($src['email'] ?? null, 120),
            'website'     => $this->sanitizeParentField($src['website'] ?? null, 150),
            'notes'       => $this->sanitizeParentField($src['notes'] ?? null, 1500, true),
        ];
    }

    protected function validateParentPayload(array $payload): ?string
    {
        if ($payload['parent_name'] !== null && \mb_strlen($payload['parent_name']) < 2) {
            return 'Nom trop court.';
        }
        if ($payload['email'] !== null && !filter_var($payload['email'], FILTER_VALIDATE_EMAIL)) {
            return 'Email invalide.';
        }
        if ($payload['phone'] !== null && \preg_match('/^[0-9 +().-]{6,30}$/', $payload['phone']) !== 1) {
            return 'Téléphone invalide.';
        }
        if ($payload['postal_code'] !== null && \preg_match('/^\d{5}$/', $payload['postal_code']) !== 1) {
            return 'Code postal invalide.';
        }
        if ($payload['website'] !== null && !filter_var($payload['website'], FILTER_VALIDATE_URL)) {
            return 'Site web invalide.';
        }
        return null;
    }

    protected function currentUserId(): int
    {
        $user = Auth::currentUser();
        return (int)($user['id'] ?? 0);
    }

    protected function flash(string $type, string $message): void
    {
        Flash::set($type, $message);
    }
}
