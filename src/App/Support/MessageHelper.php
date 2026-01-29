<?php

declare(strict_types=1);

namespace App\Support;

use App\Support\Flash;
use PDO;

trait MessageHelper
{
    use PlainTextSanitizer;

    private function handleMessagePost(PDO $pdo, ?int $userId, string $name, string $email, string $context): void
    {
        $subject = trim((string)($_POST['subject'] ?? ''));
        $body = trim((string)($_POST['message'] ?? ''));
        $priority = 'normal';

        $subject = $this->sanitizePlainText($subject, 150);
        $body    = $this->sanitizePlainText($body, 5000, true);

        if ($subject === '' || $body === '') {
            Flash::set('ok', 'Remplis l’objet et le message avant d’envoyer.');
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO admin_messages
               (context, sender_id, sender_name, sender_email, subject, body, priority, status, viewer_read)
             VALUES
               (:context, :sender_id, :sender_name, :sender_email, :subject, :body, :priority, :status, :viewer_read)'
        );
        $stmt->execute([
            ':context'      => $context,
            ':sender_id'    => $userId,
            ':sender_name'  => $name ?: 'Utilisateur',
            ':sender_email' => $email,
            ':subject'      => $subject,
            ':body'         => $body,
            ':priority'     => $priority,
            ':status'       => 'new',
            ':viewer_read'  => 0,
        ]);

        Flash::set('ok', 'Ton message a bien été transmis à l’équipe administrative.');
    }

    private function handleMessageReply(PDO $pdo, ?int $userId, int $messageId): void
    {
        if ($userId === null) {
            Flash::set('ok', 'Impossible d’identifier ton compte.');
            return;
        }

        $body = trim((string)($_POST['message'] ?? ''));
        $body = $this->sanitizePlainText($body, 4000, true);

        if ($body === '') {
            Flash::set('ok', 'Écris quelque chose pour répondre à l’équipe.');
            return;
        }

        $stmt = $pdo->prepare('SELECT 1 FROM admin_messages WHERE message_id = ? AND sender_id = ?');
        $stmt->execute([$messageId, $userId]);
        if (!$stmt->fetch()) {
            Flash::set('ok', 'Le message demandé est introuvable.');
            return;
        }

        $insert = $pdo->prepare('
            INSERT INTO admin_message_replies (message_id, admin_id, body)
            VALUES (:message_id, :admin_id, :body)
        ');
        $insert->execute([
            ':message_id' => $messageId,
            ':admin_id'   => 0,
            ':body'       => $body,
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

        Flash::set('ok', 'Ta réponse a bien été envoyée à l’équipe administrative.');
    }

    private function loadUserMessages(PDO $pdo, ?int $userId, ?string $startDate = null, ?string $endDate = null): array
    {
        if ($userId === null) {
            return [];
        }

        $conditions = ['sender_id = :sender_id', "status != 'archived'"];
        $params = [':sender_id' => $userId];

        if ($startDate !== null) {
            $conditions[] = 'created_at >= :start_date';
            $params[':start_date'] = $startDate;
        }

        if ($endDate !== null) {
            $conditions[] = 'created_at <= :end_date';
            $params[':end_date'] = $endDate;
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM admin_messages WHERE ' . implode(' AND ', $conditions) . ' ORDER BY created_at DESC'
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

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
            $messageId = (int)$row['message_id'];
            $replies[$messageId][] = $row;
        }

        return $replies;
    }

    private function buildUserName(?array $user): string
    {
        if (!$user) {
            return '';
        }

        if (!empty($user['u_name'])) {
            return (string)$user['u_name'];
        }

        $first = trim((string)($user['first_name'] ?? $user['prenom'] ?? ''));
        $last = trim((string)($user['last_name'] ?? $user['nom'] ?? ''));
        $full = trim("{$first} {$last}");

        if ($full !== '') {
            return $full;
        }

        return (string)($user['name'] ?? $user['username'] ?? 'Utilisateur');
    }
}
