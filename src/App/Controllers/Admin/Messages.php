<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Security\Auth;
use App\Support\Flash;
use App\Support\PlainTextSanitizer;
use PDO;
use PDOException;

class Messages extends BaseController
{
    use PlainTextSanitizer;

    /**
     * Tableau de bord messagerie réservé aux administrateurs.
     * Affiche les messages triés par priorité et permet d’y répondre.
     */
    public function index(): void
    {
        Auth::requireAdmin();
        $base = $this->baseUrl();
        $pdo  = $this->pdo();
        $filter = $_REQUEST['filter'] ?? 'all';
        $filterStartRaw = $_REQUEST['start_date'] ?? '';
        $filterEndRaw = $_REQUEST['end_date'] ?? '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = (string)($_POST['action'] ?? '');
            if ($action === 'mark_read') {
                $this->handleMarkRead($pdo);
            } elseif ($action === 'delete') {
                $this->handleDelete($pdo);
            } else {
                $this->handleReply($pdo);
            }
            $this->redirectToAdminMessages($base, $filter, $filterStartRaw, $filterEndRaw);
        }

        $startDate = $this->normalizeDateInput($filterStartRaw, false);
        $endDate = $this->normalizeDateInput($filterEndRaw, true);

        try {
            $query = 'SELECT * FROM admin_messages';
            $conditions = [];
            $params = [];

            if ($filter === 'new') {
                $conditions[] = 'status = :status';
                $params[':status'] = 'new';
            }

            $conditions[] = "status != 'archived'";

            if ($startDate !== null) {
                $conditions[] = 'created_at >= :start_date';
                $params[':start_date'] = $startDate;
            }

            if ($endDate !== null) {
                $conditions[] = 'created_at <= :end_date';
                $params[':end_date'] = $endDate;
            }

            if (!empty($conditions)) {
                $query .= ' WHERE ' . implode(' AND ', $conditions);
            }

            $query .= ' ORDER BY priority DESC, created_at DESC LIMIT 50';
            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $messages = [];
        }

        $replies = $this->loadReplies($pdo, array_column($messages, 'message_id'));

        $messageCount = count($messages);
        $unreadCount  = 0;
        foreach ($messages as $message) {
            if (isset($message['status']) && $message['status'] === 'new') {
                $unreadCount++;
            }
        }

        $this->render('Admin/Messages', [
            'base'         => $base,
            'messages'     => $messages,
            'messageCount' => $messageCount,
            'unreadCount'  => $unreadCount,
            'replies'      => $replies,
            'flash'        => Flash::get('ok'),
            'filter'       => $filter,
            'filterStart'  => $filterStartRaw,
            'filterEnd'    => $filterEndRaw,
        ]);
    }

    /**
     * Valide puis enregistre une réponse et clôture le message concerné.
     */
    private function handleReply(PDO $pdo): void
    {
        $messageId = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
        $replyBody = $this->sanitizePlainText((string)($_POST['reply'] ?? ''), 4000, true);

        if ($messageId <= 0 || $replyBody === '') {
            Flash::set('ok', 'Le message et la réponse sont requis.');
            return;
        }

        $existsStmt = $pdo->prepare("SELECT 1 FROM admin_messages WHERE message_id = ?");
        $existsStmt->execute([$messageId]);
        if (!$existsStmt->fetch()) {
            Flash::set('ok', 'Le message demandé est introuvable.');
            return;
        }

        $stmt = $pdo->prepare('
            INSERT INTO admin_message_replies (message_id, admin_id, body)
            VALUES (:message_id, :admin_id, :body)
        ');
        $stmt->execute([
            ':message_id' => $messageId,
            ':admin_id'   => (int)(Auth::currentUser()['id'] ?? 0),
            ':body'       => $replyBody,
        ]);

        $update = $pdo->prepare('
            UPDATE admin_messages
            SET status = :status,
                viewer_read = :viewer_read
            WHERE message_id = :message_id
        ');
        $update->execute([
            ':status'      => 'new',
            ':viewer_read' => 0,
            ':message_id'  => $messageId,
        ]);

        Flash::set('ok', 'Réponse enregistrée.');
    }

    private function handleMarkRead(PDO $pdo): void
    {
        $messageId = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
        if ($messageId <= 0) {
            Flash::set('ok', 'Message introuvable.');
            return;
        }

        $stmt = $pdo->prepare("SELECT 1 FROM admin_messages WHERE message_id = ?");
        $stmt->execute([$messageId]);
        if (!$stmt->fetch()) {
            Flash::set('ok', 'Message introuvable.');
            return;
        }

        $update = $pdo->prepare("
            UPDATE admin_messages
            SET status = 'archived'
            WHERE message_id = :message_id
        ");
        $update->execute([':message_id' => $messageId]);
        Flash::set('ok', 'Conversation marquée comme lue.');
    }

    private function handleDelete(PDO $pdo): void
    {
        $messageId = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
        if ($messageId <= 0) {
            Flash::set('ok', 'Message introuvable.');
            return;
        }

        $stmt = $pdo->prepare("SELECT 1 FROM admin_messages WHERE message_id = ?");
        $stmt->execute([$messageId]);
        if (!$stmt->fetch()) {
            Flash::set('ok', 'Message introuvable.');
            return;
        }

        try {
            $update = $pdo->prepare('
                UPDATE admin_messages
                SET status = :status
                WHERE message_id = :message_id
            ');
            $update->execute([
                ':status'     => 'archived',
                ':message_id' => $messageId,
            ]);
            Flash::set('ok', 'Conversation archivée (visible uniquement aux utilisateurs).');
        } catch (\Throwable $e) {
            Flash::set('ok', 'Impossible d’archiver la conversation.');
        }
    }

    /**
     * Charge les réponses liées aux IDs de message fournis pour pré-renseigner la vue.
     */
    private function loadReplies(PDO $pdo, array $messageIds): array
    {
        if (empty($messageIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($messageIds), '?'));
        $stmt = $pdo->prepare(
            "SELECT amr.*, u.u_name AS admin_name
             FROM admin_message_replies amr
             LEFT JOIN users u ON amr.admin_id = u.u_id
             WHERE message_id IN ($placeholders)
             ORDER BY amr.created_at ASC"
        );
        $stmt->execute($messageIds);

        $replies = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $mid             = (int)$row['message_id'];
            $replies[$mid][] = $row;
        }

        return $replies;
    }

    private function redirectToAdminMessages(string $base, string $filter, string $startDate, string $endDate): void
    {
        $params = ['route' => '/admin/messages'];
        if ($filter === 'new') {
            $params['filter'] = 'new';
        }
        if ($startDate !== '') {
            $params['start_date'] = $startDate;
        }
        if ($endDate !== '') {
            $params['end_date'] = $endDate;
        }

        header('Location: ' . $base . '/index.php?' . http_build_query($params));
        exit;
    }

    private function normalizeDateInput(?string $value, bool $endOfDay): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $date = \DateTime::createFromFormat('Y-m-d', $value);
        if ($date === false) {
            return null;
        }

        if ($endOfDay) {
            $date->setTime(23, 59, 59);
        } else {
            $date->setTime(0, 0, 0);
        }

        return $date->format('Y-m-d H:i:s');
    }

}
