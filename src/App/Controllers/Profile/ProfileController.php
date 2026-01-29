<?php
declare(strict_types=1);

namespace App\Controllers\Profile;

use App\Security\Auth;
use PDO;

final class ProfileController extends ProfileBaseController
{
    public function index(): void
    {
        $this->requireLogin();

        $pdo  = $this->pdo();
        $user = $this->currentUser();

        $error     = '';
        $ok        = '';
        $flashInfo = $this->flashInfo();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
                \http_response_code(400);
                exit('Requête invalide (CSRF).');
            }
            $action = (string)($_POST['action'] ?? '');
            if ($action === 'update_profile') {
                (new UpdateProfileController())->handle($pdo, $user, $error, $ok);
            } elseif ($action === 'update_password') {
                (new UpdatePasswordController())->handle($pdo, $user, $error, $ok);
            }
        }

        $me = $this->loadUserData($pdo, $user);
        if (!empty($me['u_email'])) {
            $_SESSION['user']['email'] = $me['u_email'];
        }

        $this->render('Profile', [
            'base'      => $this->baseUrl(),
            'error'     => $error,
            'ok'        => $ok,
            'flashInfo' => $flashInfo,
            'me'        => $me,
            'csrfToken' => Auth::csrfToken(),
        ]);
    }

    private function flashInfo(): string
    {
        if (!isset($_GET['resent'])) {
            return '';
        }
        return match ($_GET['resent']) {
            'ok'       => "Un nouvel email de confirmation vient d’être envoyé.",
            'fail'     => "L’email n’a pas pu être envoyé. Réessaie plus tard.",
            'throttle' => "Trop de demandes. Réessaie dans une minute.",
            'none'     => "Aucun changement d’email en attente.",
            default    => '',
        };
    }

    private function loadUserData(PDO $pdo, array $user): array
    {
        $stmt = $pdo->prepare("SELECT u_name, u_email, u_new_email FROM users WHERE u_id = ?");
        $stmt->execute([$user['id']]);
        $me = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
            'u_name'      => $user['name']  ?? '',
            'u_email'     => $user['email'] ?? '',
            'u_new_email' => null,
        ];

        return [
            'u_name'      => $this->sanitizePlainText((string)($me['u_name'] ?? ''), 120),
            'u_email'     => $this->sanitizePlainText((string)($me['u_email'] ?? ''), 120),
            'u_new_email' => $this->sanitizePlainText((string)($me['u_new_email'] ?? ''), 120),
        ];
    }
}
