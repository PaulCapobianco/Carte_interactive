<?php
declare(strict_types=1);

namespace App\Controllers\Admin\SessionLogs;

use App\Controllers\Admin\AdminBaseController;
use App\Security\Auth;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

abstract class SessionLogsBaseController extends AdminBaseController
{
    protected DateTimeZone $timezone;

    public function __construct()
    {
        parent::__construct();
        $this->timezone = new DateTimeZone('Europe/Paris');
    }

    protected function baseUrlPath(): string
    {
        return $this->baseUrl() . '/index.php?route=/admin/session-logs';
    }

    protected function availableDates(PDO $pdo): array
    {
        $datesStmt = $pdo->query("SELECT DATE(created_at) AS d FROM auth_activity GROUP BY d ORDER BY d DESC");
        if ($datesStmt === false) {
            return [];
        }
        return \array_map(
            static fn(array $r): string => (string)$r['d'],
            $datesStmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    protected function humanEventType(string $eventType): string
    {
        return match ($eventType) {
            'login_success'   => 'Connexion réussie',
            'logout'          => 'Déconnexion',
            'session_expired' => 'Session expirée',
            'login_failure'   => 'Échec de connexion',
            default           => $eventType,
        };
    }

    protected function humanUserLabel(string $label): string
    {
        $clean = \preg_replace('/\s*[\(<]?\s*[^\s@]+@[^\s@]+\.[^\s@]+[\)>]?\s*/', ' ', $label);
        if ($clean !== null) {
            $clean = \trim($clean);
        }
        return $clean !== '' ? $clean : $label;
    }

    protected function transformRow(array $row): array
    {
        $dt = new DateTimeImmutable((string)$row['created_at'], $this->timezone);
        $userLabel = '';
        if (!empty($row['label'])) {
            $userLabel = $this->humanUserLabel((string)$row['label']);
        } elseif (!empty($row['user_id'])) {
            $userLabel = 'Utilisateur #' . (int)$row['user_id'];
        } else {
            $userLabel = 'Inconnu';
        }

        $ip = $row['ip_address'] !== null && $row['ip_address'] !== ''
            ? (string)$row['ip_address']
            : '—';

        return [
            'ts'   => $dt->format('d/m/Y H:i:s'),
            'type' => $this->humanEventType((string)$row['event_type']),
            'user' => $userLabel,
            'ip'   => $ip,
        ];
    }

    protected function actorInfo(): array
    {
        $actor = Auth::currentUser();
        return [
            'id'    => isset($actor['id']) ? (int)$actor['id'] : null,
            'email' => $actor['email'] ?? $actor['u_email'] ?? null,
            'ip'    => $_SERVER['REMOTE_ADDR'] ?? null,
        ];
    }
}
