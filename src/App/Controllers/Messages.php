<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Security\Auth;
use App\Support\Flash;
use App\Support\MessageHelper;
use PDO;

class Messages extends BaseController
{
    use MessageHelper;

    /**
     * Affiche la boîte de message de l'utilisateur connecté
     * et traite l'envoi d'un nouveau message.
     */
    public function index(): void
    {
        Auth::requireLogin();
        $base = $this->baseUrl();
        $pdo  = $this->pdo();
        $user = Auth::currentUser();

        $name   = $this->buildUserName($user);
        $email  = $user['email'] ?? $user['u_email'] ?? '';
        $userId = isset($user['id']) ? (int)$user['id'] : null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['mark_read'])) {
                $messageId = isset($_POST['message_id']) ? (int)$_POST['message_id'] : null;
                $this->markMessagesAsRead($pdo, $userId, $messageId);
                Flash::set('ok', 'Conversation marquée comme lue.');
            } else {
                $messageId = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
                if ($messageId > 0) {
                    $this->handleMessageReply($pdo, $userId, $messageId);
                } else {
                    // Le trait MessageHelper encapsule la logique de sauvegarde pour les nouveaux messages.
                    $this->handleMessagePost($pdo, $userId, $name, $email, 'user-messages');
                }
            }
            header('Location: ' . $base . '/index.php?route=/messages');
            exit;
        }


        $filterStartRaw = $_GET['start_date'] ?? '';
        $filterEndRaw = $_GET['end_date'] ?? '';
        $startDate = $this->normalizeDateInput($filterStartRaw, false);
        $endDate = $this->normalizeDateInput($filterEndRaw, true);
        $messages = $this->loadUserMessages($pdo, $userId, $startDate, $endDate);
        $replies  = $this->loadReplies($pdo, array_column($messages, 'message_id'));

        $this->render('Messages', [
            'base'        => $base,
            'userName'    => $name,
            'messages'    => $messages,
            'replies'     => $replies,
            'flash'       => Flash::get('ok'),
            'filterStart' => $filterStartRaw,
            'filterEnd'   => $filterEndRaw,
        ]);
    }

    private function markMessagesAsRead(PDO $pdo, ?int $userId, ?int $messageId = null): void
    {
        if ($userId === null) {
            return;
        }

        $stmt = $pdo->prepare("
            UPDATE admin_messages
            SET viewer_read = 1
            WHERE sender_id = :sender_id
              AND status != 'archived'
              " . ($messageId !== null ? 'AND message_id = :message_id' : '') . "
        ");
        $params = [':sender_id' => $userId];
        if ($messageId !== null) {
            $params[':message_id'] = $messageId;
        }
        $stmt->execute($params);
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
