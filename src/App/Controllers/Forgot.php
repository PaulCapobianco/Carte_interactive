<?php
// site_carte_interactive_refacto/src/App/Controllers/Forgot.php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Security\Auth;
use App\Support\ThrottleStore;
use PDO;

require_once \dirname(__DIR__, 3) . '/config/mailer.php';

/**
 * Contrôleur de demande de réinitialisation de mot de passe.
 *
 * Responsabilités :
 * - affichage du formulaire "mot de passe oublié",
 * - validation de la requête (CSRF, email),
 * - génération et enregistrement du token de reset,
 * - envoi de l’email de réinitialisation,
 * - mécanismes de throttling (par IP et par email).
 *
 * Remarque design :
 * - ce contrôleur ne divulgue jamais si un compte existe ou non pour l’email donné ;
 * - tous les messages “fonctionnels” sont neutres pour limiter l’énumération d’emails.
 */
final class Forgot extends BaseController
{
    /**
     * Point d’entrée principal : affiche le formulaire et traite l’éventuel POST.
     */
    public function index(): void
    {
        // Accès public (session déjà initialisée via Auth::bootstrap() dans index.php)
        $pdo = $this->pdo();

        // Empêche l’indexation de la page par les moteurs de recherche
        \header('X-Robots-Tag: noindex, nofollow', true);

        $base = $this->baseUrl();

        $ok    = '';
        $error = '';

        // Traitement du formulaire de demande de reset
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            // Protection CSRF : on refuse toute requête sans jeton valide.
            if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
                \http_response_code(400);
                exit('Requête invalide (CSRF).');
            }

            // Délai aléatoire pour atténuer les signaux temporels côté attaquant
            // (rend plus difficile la détection de cas "email existe / n’existe pas").
            \usleep(\random_int(200000, 450000));

            // IP client utilisée pour le throttling et le logging
            $ip = \function_exists('client_ip')
                ? \client_ip()
                : (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');

            // Normalisation basique de l’email + clé logique de throttling par email
            $email    = \strtolower(\trim((string)($_POST['email'] ?? '')));
            $emailKey = $email !== '' ? 'fpuser:' . \hash('sha256', $email) : null;

            // Limite de tentatives : 8 essais / 15 minutes par IP et par email.
            // Si l’une des deux limites est atteinte, on renvoie un message neutre.
            if ($this->thrBlocked("fp:$ip", 8, 900) || ($emailKey && $this->thrBlocked($emailKey, 8, 900))) {
                $ok = "Si un compte existe, un email de réinitialisation a été envoyé.";
            } else {
                // Anti-abus session : 1 demande / 60s pour la même session
                if (\session_status() !== \PHP_SESSION_ACTIVE) {
                    @\session_start();
                }

                $_SESSION['pwd_reset_last'] = $_SESSION['pwd_reset_last'] ?? 0;
                if (\time() - (int)$_SESSION['pwd_reset_last'] < 60) {
                    // Même message que pour le throttling IP/email → pas de fuite d’info
                    $ok = "Si un compte existe, un email de réinitialisation a été envoyé.";
                } else {
                    $_SESSION['pwd_reset_last'] = \time();

                    // On ne poursuit que si l’email a un format valide
                    if (\filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                        // Réponse constante : on ne révèle pas l’existence ou non du compte.
                        $stmt = $pdo->prepare("
                            SELECT u_id, u_name, email_verified_at 
                            FROM users 
                            WHERE u_email = ?
                        ");
                        $stmt->execute([$email]);
                        $u = $stmt->fetch(PDO::FETCH_ASSOC);

                        // Seuls les comptes dont l’email est vérifié peuvent demander un reset
                        if ($u && !empty($u['email_verified_at'])) {
                            // Token “brut” envoyé dans le lien + hash stocké en base
                            $plain   = \bin2hex(\random_bytes(32));  // jeton brut envoyé par email
                            $hash    = \hash('sha256', $plain);       // hash stocké en base
                            $expires = (new \DateTime('+1 hour'))->format('Y-m-d H:i:s');

                            // Métadonnées pour audit / sécurité
                            $ua    = \substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
                            $ipEff = $ip;

                            try {
                                $pdo->beginTransaction();

                                // Invalidation des anciens tokens de reset non consommés
                                $stmtOld = $pdo->prepare("
                                  UPDATE tokens
                                     SET consumed_at = NOW()
                                   WHERE user_id = :uid
                                     AND type = 'password_reset'
                                     AND consumed_at IS NULL
                                ");
                                $stmtOld->execute([':uid' => $u['u_id']]);

                                // Enregistrement d’un nouveau token
                                // NB : IP stockée en binaire via INET6_ATON pour IPv4/IPv6.
                                $ins = $pdo->prepare("
                                  INSERT INTO tokens (user_id, type, token_hash, issued_at, expires_at, max_attempts, meta_ua, meta_ip)
                                  VALUES (:uid, 'password_reset', :th, NOW(), :exp, :max_attempts, :ua, INET6_ATON(:ip))
                                ");
                                $ins->execute([
                                    ':uid'          => (int)$u['u_id'],
                                    ':th'           => $hash,
                                    ':exp'          => $expires,
                                    ':max_attempts' => 10,
                                    ':ua'           => $ua,
                                    ':ip'           => $ipEff,
                                ]);

                                $pdo->commit();

                                // Envoi de l’email de réinitialisation.
                                // L’appel est "silencieux" (@) pour éviter de casser le flux en prod.
                                @\send_password_reset_email($email, (string)$u['u_name'], $plain);
                            } catch (\Throwable $e) {
                                // En cas de problème sur la persistance du token, on log mais on reste
                                // silencieux côté utilisateur pour ne rien révéler de l’état interne.
                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }
                                \error_log('[Forgot] erreur token reset: ' . $e->getMessage());
                            }
                        }

                        // Message neutre, identique dans tous les cas (compte existant ou non)
                        $ok = "Si un compte existe, un email de réinitialisation a été envoyé.";
                    } else {
                        // Dans ce cas uniquement, on informe de la non-validité de l’email
                        $error = "Adresse email invalide.";
                    }
                }

                // Incrément des compteurs de throttling (IP + email)
                // Toujours fait, même si l’email n’existe pas, pour uniformiser le comportement.
                $this->thrBump("fp:$ip", 900);
                if ($emailKey) {
                    $this->thrBump($emailKey, 900);
                }
            }
        }

        // Assets utilisés par la vue (logo + bannière)
        $logoPng   = $base . '/img/logo-mroad.webp';
        $bannerImg = $base . '/img/fond2.webp';

        // Rendu de la vue Forgot (formulaire de demande de reset)
        $this->render('Forgot', [
            'base'      => $base,
            'ok'        => $ok,
            'error'     => $error,
            'logoPng'   => $logoPng,
            'bannerImg' => $bannerImg,
            'csrfToken' => Auth::csrfToken(),
        ]);
    }

    /**
     * Indique si un identifiant est bloqué (trop de tentatives) dans la fenêtre donnée.
     */
    private function thrBlocked(string $key, int $max = 8, int $window = 900): bool
    {
        return ThrottleStore::count($key, $window) >= $max;
    }

    /**
     * Incrémente le compteur de tentatives pour une clé de throttling.
     */
    private function thrBump(string $key, int $window = 900): void
    {
        ThrottleStore::increment($key, $window);
    }
}
