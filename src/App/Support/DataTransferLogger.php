<?php
// site_carte_interactive_refacto/src/App/Support/DataTransferLogger.php
declare(strict_types=1);

namespace App\Support;

use PDO;
use App\Core\Database;

final class DataTransferLogger
{
    /**
     * Enregistre un import/export dans la table data_transfer_logs.
     *
     * @param string     $actionType libellé court (import_excel, export_companies...)
     * @param int|null   $userId     identifiant utilisateur (si connu)
     * @param string|null $filePath  nom de fichier ou chemin associé
     * @param array      $context    données supplémentaires (filtres, options...)
     */
    public static function log(string $actionType, ?int $userId, ?string $filePath, array $context = []): void
    {
        try {
            $pdo = Database::getConnection();
            if (!$pdo instanceof PDO) {
                return;
            }

            $stmt = $pdo->prepare("
                INSERT INTO data_transfer_logs (action_type, user_id, file_path, context_json, created_at)
                VALUES (:action, :user, :file, :ctx, NOW())
            ");
            $stmt->execute([
                ':action' => $actionType,
                ':user'   => $userId ?: null,
                ':file'   => $filePath,
                ':ctx'    => \json_encode($context, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            ]);
        } catch (\Throwable $e) {
            \error_log('[DataTransferLogger] ' . $e->getMessage());
        }
    }
}
