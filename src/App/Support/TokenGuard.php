<?php
// site_carte_interactive_refacto/src/App/Support/TokenGuard.php
declare(strict_types=1);

namespace App\Support;

use PDO;

final class TokenGuard
{
    /**
     * Indique si un token est verrouillé.
     *
     * @param array $row Ligne issue de la table tokens (doit contenir locked_at)
     */
    public static function isLocked(array $row): bool
    {
        if (!isset($row['locked_at'])) {
            return false;
        }
        $locked = (string)$row['locked_at'];
        return $locked !== '' && $locked !== '0000-00-00 00:00:00';
    }

    /**
     * Incrémente le compteur d'essais pour un token et renvoie son état.
     *
     * @return array{attempt_count:int,max_attempts:int,locked_at:?string}
     */
    public static function registerAttempt(PDO $pdo, int $tokenId): array
    {
        $stmt = $pdo->prepare("
            UPDATE tokens
               SET attempt_count = attempt_count + 1,
                   last_attempt_at = CURRENT_TIMESTAMP,
                   locked_at = CASE WHEN (attempt_count + 1) >= max_attempts THEN CURRENT_TIMESTAMP ELSE locked_at END
             WHERE id = :id
        ");
        $stmt->execute([':id' => $tokenId]);

        return self::state($pdo, $tokenId);
    }

    /**
     * Récupère l'état minimal d'un token.
     *
     * @return array{attempt_count:int,max_attempts:int,locked_at:?string}
     */
    public static function state(PDO $pdo, int $tokenId): array
    {
        $stmt = $pdo->prepare("SELECT attempt_count, max_attempts, locked_at FROM tokens WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $tokenId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['attempt_count' => 0, 'max_attempts' => 0, 'locked_at' => null];
        }

        return [
            'attempt_count' => (int)($row['attempt_count'] ?? 0),
            'max_attempts'  => (int)($row['max_attempts'] ?? 0),
            'locked_at'     => $row['locked_at'] ?? null,
        ];
    }
}
