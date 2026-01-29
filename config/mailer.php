<?php
// site_carte_interactive_refacto/config/mailer.php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use App\Service\MailerService;

// Autoload du projet : nécessaire ici pour garantir la disponibilité
// de PHPMailer, MailerService et de toutes leurs dépendances, même si
// ce fichier est appelé de manière isolée.
require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Point d'entrée unique pour la configuration de l'envoi d'e-mails.
 *
 * Ce fichier expose des helpers globaux utilisés par le code historique
 * (fonctions mailer_*) et délègue le travail réel à MailerService.
 *
 * Objectif : fournir une façade procédurale, sans disperser la création
 * et la configuration de PHPMailer dans tout le code applicatif.
 */

/**
 * Retourne une instance unique de MailerService (pattern singleton).
 *
 * Permet d'éviter de recréer la configuration mail à chaque appel
 * tout en restant compatible avec un code fonctionnel existant.
 *
 * @return MailerService Instance partagée pour l'envoi d'e-mails
 */
if (!function_exists('mailer_service')) {
    function mailer_service(): MailerService
    {
        // Variable statique partagée entre tous les appels à mailer_service()
        static $svc = null;

        // Si le service a déjà été instancié, on le réutilise
        if ($svc instanceof MailerService) {
            return $svc;
        }

        // Première initialisation : la configuration interne est déléguée
        // à MailerService (lecture .env, paramètres SMTP, etc.).
        $svc = new MailerService();
        return $svc;
    }
}

/**
 * Raccourci de lecture de configuration pour le mailer.
 *
 * @param string $key     Nom de la clé de configuration (env ou autre).
 * @param mixed  $default Valeur par défaut si la clé est absente.
 *
 * @return mixed          Valeur résolue ou valeur par défaut
 *
 * Permet de centraliser la logique de lecture de configuration liée
 * au mail dans MailerService, plutôt que d'interroger directement
 * les variables d'environnement partout dans le code.
 */
if (!function_exists('mailer_env')) {
    function mailer_env(string $key, $default = null)
    {
        return mailer_service()->getEnv($key, $default);
    }
}

/**
 * Construit une URL absolue vers le répertoire /public de l'application.
 *
 * @param string $pathRelativeToPublic Chemin relatif à /public (ex. "img/logo.png").
 *
 * @return string URL absolue exploitable dans les e-mails (images, liens…)
 *
 * Utilisé pour générer des liens cliquables dans les e-mails vers
 * les ressources publiques de l'application (assets, pages, etc.).
 */
if (!function_exists('build_public_url')) {
    function build_public_url(string $pathRelativeToPublic): string
    {
        return mailer_service()->buildPublicUrl($pathRelativeToPublic);
    }
}

/**
 * Fabrique un objet PHPMailer préconfiguré selon l'environnement.
 *
 * Permet d'envoyer un e-mail personnalisé tout en réutilisant la
 * configuration centralisée de MailerService.
 *
 * @return PHPMailer Instance prête à l'emploi (host, port, auth, etc.)
 *
 * Les appels qui ont besoin d'ajuster le sujet, le corps, les pièces
 * jointes, etc., peuvent partir de cet objet "standardisé".
 */
if (!function_exists('create_mailer')) {
    function create_mailer(): PHPMailer
    {
        return mailer_service()->createMailer();
    }
}

/**
 * Enveloppe un contenu HTML dans un gabarit commun (header/footer, styles…).
 *
 * @param string $innerHtml Contenu spécifique au mail.
 *
 * @return string HTML complet prêt à être envoyé par PHPMailer
 *
 * Permet d'assurer une cohérence visuelle entre tous les e-mails
 * (logo, styles de base, pied de page, mentions légales, etc.).
 */
if (!function_exists('mail_html_shell')) {
    function mail_html_shell(string $innerHtml): string
    {
        return mailer_service()->wrapHtml($innerHtml);
    }
}

/**
 * Envoie l'e-mail de vérification lors de la création de compte.
 *
 * @param string $toEmail Adresse du destinataire.
 * @param string $toName  Nom affiché du destinataire.
 * @param string $token   Jeton de vérification à inclure dans le lien.
 *
 * @return bool true si l'envoi a réussi, false sinon
 *
 * Cette fonction sert de façade pour le code historique : on conserve
 * une signature procédurale simple tout en profitant d'un service objet.
 */
if (!function_exists('send_verification_email')) {
    function send_verification_email(string $toEmail, string $toName, string $token): bool
    {
        return mailer_service()->sendVerificationEmail($toEmail, $toName, $token);
    }
}

/**
 * Envoie l'e-mail de vérification lors d'un changement d'adresse e-mail.
 *
 * @param string $toEmail Nouvelle adresse e-mail à vérifier.
 * @param string $toName  Nom affiché du destinataire.
 * @param string $token   Jeton de vérification à inclure dans le lien.
 *
 * @return bool true si l'envoi a réussi, false sinon
 *
 * Utilisé dans les scénarios où l'utilisateur modifie son adresse mail
 * et doit prouver qu'il a bien accès à la nouvelle boîte.
 */
if (!function_exists('send_email_change_verification')) {
    function send_email_change_verification(string $toEmail, string $toName, string $token): bool
    {
        return mailer_service()->sendEmailChangeVerification($toEmail, $toName, $token);
    }
}

/**
 * Envoie l'e-mail de réinitialisation de mot de passe.
 *
 * @param string $toEmail Adresse e-mail du titulaire du compte.
 * @param string $toName  Nom affiché du destinataire.
 * @param string $token   Jeton de réinitialisation permettant de sécuriser le lien.
 *
 * @return bool true si l'envoi a réussi, false sinon
 *
 * Le token contenu dans l'URL permet de vérifier l'identité du demandeur
 * et de limiter la fenêtre de validité de la réinitialisation.
 */
if (!function_exists('send_password_reset_email')) {
    function send_password_reset_email(string $toEmail, string $toName, string $token): bool
    {
        return mailer_service()->sendPasswordResetEmail($toEmail, $toName, $token);
    }
}
