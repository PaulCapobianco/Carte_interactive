<?php
// site_carte_interactive_refacto/src/App/Support/SecurityLog.php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

final class SecurityLog
{
    /**
     * Enregistre un événement de sécurité dans la base.
     *
     * @param string $event   Identifiant court (IMPORT_DENIED, EXPORT_DONE…)
     * @param array  $context Contexte additionnel encodé en JSON (IP, utilisateur, etc.).
     */
    public static function write(string $event, array $context = []): void
    {
        $actorId     = self::extractInt($context, 'actor_id');
        $targetId    = self::extractInt($context, 'target_id');
        $actorEmail  = self::extractString($context, 'actor_email');
        $targetEmail = self::extractString($context, 'target_email');
        $ip          = self::extractString($context, 'ip')
            ?? self::extractString($context, 'ip_address')
            ?? ($_SERVER['REMOTE_ADDR'] ?? null);

        $contextJson = \json_encode($context, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        if ($contextJson === false) {
            $contextJson = null;
        }

        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("
                INSERT INTO security_logs
                    (event, actor_id, actor_email, target_id, target_email, ip_address, context_json)
                VALUES
                    (:event, :actor_id, :actor_email, :target_id, :target_email, :ip, :context)
            ");
            $stmt->execute([
                ':event'        => $event,
                ':actor_id'     => $actorId,
                ':actor_email'  => $actorEmail,
                ':target_id'    => $targetId,
                ':target_email' => $targetEmail,
                ':ip'           => $ip,
                ':context'      => $contextJson,
            ]);
        } catch (\Throwable $e) {
            @\error_log('[SecurityLog] ' . $e->getMessage());
        }
    }

    private static function extractInt(array $context, string $key): ?int
    {
        if (!isset($context[$key])) {
            return null;
        }

        $value = $context[$key];
        if (\is_int($value)) {
            return $value;
        }

        if (\is_numeric($value)) {
            return (int)$value;
        }

        return null;
    }

    private static function extractString(array $context, string $key): ?string
    {
        if (!isset($context[$key])) {
            return null;
        }

        $value = \trim((string)$context[$key]);

        return $value === '' ? null : $value;
    }
}
