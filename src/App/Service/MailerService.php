<?php
// site_carte_interactive_refacto/src/App/Service/MailerService.php
declare(strict_types=1);

namespace App\Service;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Throwable;

/**
 * Service centralisé pour l’envoi des emails applicatifs
 * (inscription, changement d’email, réinitialisation de mot de passe).
 *
 * Ce service encapsule :
 * - la récupération de la configuration SMTP via les variables d’environnement ;
 * - la construction d’URL absolues cohérentes vers le front controller ;
 * - la configuration homogène de PHPMailer (charset, HTML, from, reply-to, TLS…) ;
 * - la génération de contenus HTML/textes pour les mails fonctionnels.
 *
 * L’idée est que le reste de l’application ne manipule pas directement PHPMailer
 * ni ne se préoccupe des détails SMTP ou des URLs : il appelle simplement les
 * méthodes métier (sendVerificationEmail, sendEmailChangeVerification, etc.).
 */
final class MailerService
{
    public function __construct()
    {
    }

    /**
     * Récupère une variable d’environnement avec valeur par défaut.
     * Utilise la fonction globale env() si disponible, sinon $_ENV / getenv().
     *
     * @param string $key     Nom de la variable d’environnement
     * @param mixed  $default Valeur retournée si la variable est absente ou vide
     *
     * @return mixed
     *
     * Cette méthode permet d’unifier la lecture de la configuration, tout en
     * restant compatible avec un éventuel helper global env() utilisé ailleurs.
     */
    public function getEnv(string $key, $default = null)
    {
        if (\function_exists('env')) {
            $v = \env($key, null);
            return $v === null ? $default : $v;
        }

        $v = $_ENV[$key] ?? \getenv($key);
        return ($v === false || $v === null) ? $default : $v;
    }

    /**
     * Construit une URL absolue vers une ressource située sous /public.
     * Priorise APP_URL, puis BASE_PUBLIC_PATH, puis la requête courante.
     *
     * On essaie d’abord d’utiliser une APP_URL explicite (en prod, staging, etc.),
     * puis une base configurée, et en dernier recours on reconstruit via HOST +
     * SCRIPT_NAME pour les environnements simples.
     */
    public function buildPublicUrl(string $pathRelativeToPublic): string
    {
        if ($pathRelativeToPublic === '' || $pathRelativeToPublic[0] !== '/') {
            $pathRelativeToPublic = '/' . $pathRelativeToPublic;
        }

        // 1) APP_URL prioritaire (ex: "https://carte.mroad.fr/public")
        $appUrl = \rtrim((string) $this->getEnv('APP_URL', ''), '/');
        if ($appUrl !== '') {
            return $appUrl . $pathRelativeToPublic;
        }

        // 2) Reconstruction à partir de la requête (BASE_PUBLIC_PATH ou SCRIPT_NAME)
        $basePublic = \rtrim((string) $this->getEnv('BASE_PUBLIC_PATH', ''), '/');

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        $scheme  = $isHttps ? 'https' : 'http';

        $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';

        // Si une base publique explicite est fournie, on s’appuie dessus
        if ($basePublic !== '') {
            return "{$scheme}://{$host}{$basePublic}{$pathRelativeToPublic}";
        }

        // Dernier fallback : on repart de SCRIPT_NAME (chemin vers index.php)
        $currentBase = \rtrim(\dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        return "{$scheme}://{$host}{$currentBase}{$pathRelativeToPublic}";
    }

    /**
     * Instancie et configure PHPMailer à partir des variables d’environnement.
     *
     * @throws Exception Si les identifiants SMTP sont absents ou incomplets
     *
     * Cette méthode centralise :
     * - choix du host / port / chiffrement ;
     * - choix de l’expéditeur (From) et du Reply-To ;
     * - configuration HTML / charset ;
     * - éventuel forçage IPv4 (utile sur certains hébergements).
     */
    public function createMailer(): PHPMailer
    {
        $mail = new PHPMailer(true);

        // Paramètres SMTP issus du .env / environnement
        $host      = (string) $this->getEnv('MAIL_HOST', 'smtp.gmail.com');
        $port      = (int) $this->getEnv('MAIL_PORT', 587);
        $from      = (string) $this->getEnv('GMAIL_USERNAME', '');
        $fromName  = (string) $this->getEnv('MAIL_FROM_NAME', "M'Road Experiences");
        $username  = (string) $this->getEnv('GMAIL_USERNAME', '');
        $password  = (string) $this->getEnv('GMAIL_PASSWORD', '');
        $forceIPv4 = \filter_var($this->getEnv('MAIL_FORCE_IPV4', 'false'), \FILTER_VALIDATE_BOOLEAN);

        // Sans identifiants, on signale un problème de configuration côté serveur
        if ($username === '' || $password === '') {
            throw new Exception('Config SMTP manquante : GMAIL_USERNAME / GMAIL_PASSWORD');
        }

        // Configuration du transport SMTP
        $mail->isSMTP();
        $mail->SMTPAuth   = true;
        // Certains hébergeurs résolvent mal en IPv6 : option MAIL_FORCE_IPV4 pour contourner
        $mail->Host       = $forceIPv4 ? \gethostbyname($host) : $host;
        $mail->Port       = $port;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

        $mail->Username   = $username;
        $mail->Password   = $password;

        // From / Reply-To : on priorise MAIL_FROM ou GMAIL_USERNAME comme fallback
        $fromEmail = $from !== '' ? $from : $username;
        $mail->setFrom($fromEmail, $fromName);
        $mail->addReplyTo($fromEmail, $fromName);

        // Contenu au format HTML + encodage UTF-8
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';

        return $mail;
    }

    /**
     * Enveloppe un contenu HTML dans un gabarit commun de marque.
     *
     * Permet d’avoir :
     * - un header cohérent ("M'Road Experiences") ;
     * - un corps central où s’insère le contenu spécifique du mail ;
     * - un footer standardisé expliquant le contexte de l’email.
     */
    public function wrapHtml(string $innerHtml): string
    {
        return
            '<div style="margin:0;padding:24px;background-color:#f3f4f6;font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;">'
          . '  <table role="presentation" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;border:1px solid #e5e7eb;box-shadow:0 12px 30px rgba(15,23,42,.08);">'
          . '    <tr>'
          . '      <td style="padding:18px 24px;border-bottom:1px solid #e5e7eb;text-align:center;">'
          . '        <div style="font-weight:700;font-size:18px;color:#0f172a;">M&#39;Road Experiences</div>'
          . '      </td>'
          . '    </tr>'
          . '    <tr>'
          . '      <td style="padding:20px 24px;font-size:15px;line-height:1.6;color:#0f172a;">'
          .            $innerHtml
          . '      </td>'
          . '    </tr>'
          . '    <tr>'
          . '      <td style="padding:14px 24px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;text-align:center;">'
          . '        Cet email a été envoyé automatiquement par la carte interactive M&#39;Road. Merci de ne pas y répondre.'
          . '      </td>'
          . '    </tr>'
          . '  </table>'
          . '</div>';
    }

    /**
     * Envoie l’email de validation d’inscription.
     *
     * - génère le lien vers /verify avec le token fourni ;
     * - construit un HTML "brandé" + une version texte simple (AltBody) ;
     * - renvoie true si PHPMailer::send() ne lève pas d’exception.
     */
    public function sendVerificationEmail(string $toEmail, string $toName, string $token): bool
    {
        $verifyUrl = $this->buildRouteUrl('/verify', ['token' => $token]);
        $subject  = 'Confirme ton inscription';
        $safeName = \htmlspecialchars($toName, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl  = \htmlspecialchars($verifyUrl, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        $inner = ''
            . '<p>Bonjour <strong>' . $safeName . '</strong>,</p>'
            . '<p>Merci de ton inscription sur la carte interactive M&#39;Road.</p>'
            . '<p>Pour finaliser la création de ton compte et valider ton adresse email, clique sur le bouton ci-dessous&nbsp;:</p>'
            . '<p style="text-align:center;margin:22px 0;">'
            . '  <a href="' . $safeUrl . '"'
            . '     style="display:inline-block;padding:10px 20px;border-radius:999px;background-color:#EE283B;color:#ffffff;text-decoration:none;font-weight:600;">'
            . '    Valider mon email'
            . '  </a>'
            . '</p>'
            . '<p style="font-size:13px;color:#6b7280;margin-top:10px;">'
            . '  Ce lien est valable <strong>48&nbsp;heures</strong>. Passé ce délai, il faudra recommencer la procédure d’inscription.'
            . '</p>';

        $html = $this->wrapHtml($inner);
        $text = "Bonjour {$toName},\n\n"
              . "Merci de ton inscription sur la carte interactive M'Road.\n"
              . "Pour valider ton adresse email, clique sur ce lien (valable 48h) :\n"
              . "{$verifyUrl}\n\n"
              . "Si tu n'es pas à l'origine de cette inscription, tu peux ignorer cet email.\n";

        return $this->sendTemplatedEmail('signup', $toEmail, $toName, $subject, $html, $text);
    }

    /**
     * Envoie l’email de confirmation de changement d’adresse.
     *
     * Le flux est similaire à sendVerificationEmail, mais le message explique le
     * contexte (changement d’email) et renvoie vers la même route /verify avec
     * un token de type email_change.
     */
    public function sendEmailChangeVerification(string $toEmail, string $toName, string $token): bool
    {
        $verifyUrl = $this->buildRouteUrl('/verify', ['token' => $token]);
        $subject  = 'Confirme ta nouvelle adresse email';
        $safeName = \htmlspecialchars($toName, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl  = \htmlspecialchars($verifyUrl, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        $inner = ''
            . '<p>Bonjour <strong>' . $safeName . '</strong>,</p>'
            . '<p>Tu as demandé à modifier l’adresse email de ton compte sur la carte interactive M&#39;Road.</p>'
            . '<p>Pour confirmer ce changement, clique sur le bouton ci-dessous&nbsp;:</p>'
            . '<p style="text-align:center;margin:22px 0;">'
            . '  <a href="' . $safeUrl . '"'
            . '     style="display:inline-block;padding:10px 20px;border-radius:999px;background-color:#EE283B;color:#ffffff;text-decoration:none;font-weight:600;">'
            . '    Valider mon nouvel email'
            . '  </a>'
            . '</p>'
            . '<p style="font-size:13px;color:#6b7280;margin-top:10px;">'
            . '  Ce lien est valable <strong>48&nbsp;heures</strong>. Si tu n’es pas à l’origine de cette demande, tu peux ignorer cet email.'
            . '</p>';

        $html = $this->wrapHtml($inner);
        $text = "Bonjour {$toName},\n\n"
              . "Tu as demandé à changer l'adresse email de ton compte sur la carte interactive M'Road.\n"
              . "Pour confirmer, clique sur ce lien (valable 48h) :\n"
              . "{$verifyUrl}\n\n"
              . "Si tu n'es pas à l'origine de cette demande, tu peux ignorer cet email.\n";

        return $this->sendTemplatedEmail('change', $toEmail, $toName, $subject, $html, $text);
    }

    /**
     * Envoie l’email de réinitialisation de mot de passe.
     *
     * Utilisé par le flux "Mot de passe oublié" : le token transmis est lié
     * à un enregistrement de type password_reset dans la table tokens et
     * redirige vers la route /reset.
     */
    public function sendPasswordResetEmail(string $toEmail, string $toName, string $token): bool
    {
        $resetUrl = $this->buildRouteUrl('/reset', ['token' => $token]);
        $subject  = 'Réinitialisation de mot de passe';
        $safeName = \htmlspecialchars($toName, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl  = \htmlspecialchars($resetUrl, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        $inner = ''
            . '<p>Bonjour <strong>' . $safeName . '</strong>,</p>'
            . '<p>Tu as demandé à réinitialiser le mot de passe de ton compte sur la carte interactive M&#39;Road.</p>'
            . '<p>Pour choisir un nouveau mot de passe, clique sur le bouton ci-dessous&nbsp;:</p>'
            . '<p style="text-align:center;margin:22px 0;">'
            . '  <a href="' . $safeUrl . '"'
            . '     style="display:inline-block;padding:10px 20px;border-radius:999px;background-color:#111827;color:#ffffff;text-decoration:none;font-weight:600;">'
            . '    Réinitialiser mon mot de passe'
            . '  </a>'
            . '</p>'
            . '<p style="font-size:13px;color:#6b7280;margin-top:10px;">'
            . '  Ce lien est valable <strong>1&nbsp;heure</strong>. Si tu n’es pas à l’origine de cette demande, tu peux ignorer cet email.'
            . '</p>';

        $html = $this->wrapHtml($inner);
        $text = "Bonjour {$toName},\n\n"
              . "Tu as demandé à réinitialiser le mot de passe de ton compte sur la carte interactive M'Road.\n"
              . "Pour choisir un nouveau mot de passe, clique sur ce lien (valable 1h) :\n"
              . "{$resetUrl}\n\n"
              . "Si tu n'es pas à l'origine de cette demande, tu peux ignorer cet email.\n";

        return $this->sendTemplatedEmail('pwd reset', $toEmail, $toName, $subject, $html, $text);
    }

    /**
     * Envoie un email d'invitation (création par admin) qui combine
     * la vérification d'email et le choix du premier mot de passe.
     */
    public function sendUserInviteEmail(string $toEmail, string $toName, string $verifyToken, string $resetToken): bool
    {
        $inviteUrl = $this->buildRouteUrl('/verify', [
            'token' => $verifyToken,
            'reset' => $resetToken,
        ]);
        $subject   = 'Active ton compte M\'Road et choisis ton mot de passe';
        $safeName  = \htmlspecialchars($toName, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $safeInvite= \htmlspecialchars($inviteUrl, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        $inner = ''
            . '<p>Bonjour <strong>' . $safeName . '</strong>,</p>'
            . '<p>Un administrateur a créé un compte pour toi sur la carte interactive M&#39;Road.</p>'
            . '<p>Clique sur le bouton ci-dessous pour valider ton email et définir ton mot de passe :</p>'
            . '<p style="text-align:center;margin:18px 0;">'
            . '  <a href="' . $safeInvite . '"'
            . '     style="display:inline-block;padding:10px 20px;border-radius:999px;background-color:#111827;color:#ffffff;text-decoration:none;font-weight:600;">'
            . '    Activer mon compte'
            . '  </a>'
            . '</p>'
            . '<p style="font-size:13px;color:#6b7280;margin-top:10px;">'
            . '  Le lien est valable 48h. Après confirmation, tu seras redirigé vers la page pour choisir ton mot de passe (valable 1h).'
            . '</p>';

        $html = $this->wrapHtml($inner);
        $text = "Bonjour {$toName},\n\n"
              . "Un administrateur a créé un compte pour toi sur la carte interactive M'Road.\n"
              . "Valide ton email et définis ton mot de passe avec ce lien (email 48h, mot de passe 1h) :\n"
              . "{$inviteUrl}\n";

        return $this->sendTemplatedEmail('invite', $toEmail, $toName, $subject, $html, $text);
    }

    private function buildRouteUrl(string $route, array $params = []): string
    {
        $params = ['route' => $route] + $params;
        $baseUrl = $this->buildPublicUrl('/index.php');
        $query = \http_build_query($params);
        return $baseUrl . '?' . $query;
    }

    private function sendTemplatedEmail(string $context, string $toEmail, string $toName, string $subject, string $html, string $text): bool
    {
        try {
            $mail = $this->createMailer();
            $mail->addAddress($toEmail, $toName);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $text;
            $mail->send();
            return true;
        } catch (Throwable $e) {
            \error_log("[MAIL {$context}] " . $e->getMessage());
            return false;
        }
    }
}
