<?php
// site_carte_interactive_refacto/src/App/Controllers/PrivacyPolicy.php
declare(strict_types=1);

namespace App\Controllers;

/**
 * Contrôleur de la page Politique de confidentialité.
 *
 * Rôle :
 * - Exposer une action minimale pour afficher la page de politique de confidentialité ;
 * - Fournir à la vue la base URL pour permettre la résolution correcte des liens et assets.
 *
 * Remarques :
 * - Aucun accès à la base de données ici : tout le contenu est statique
 *   et maintenu dans la vue "PrivacyPolicy".
 * - Garder ce contrôleur léger permet de séparer clairement la logique
 *   applicative (quasi nulle ici) du contenu légal (dans la vue).
 */
final class PrivacyPolicy extends BaseController
{
    /**
     * Affiche la page de politique de confidentialité.
     *
     * Étapes :
     *  1. Récupère la base URL calculée dynamiquement (utile si l’appli
     *     est servie depuis un sous-dossier).
     *  2. Passe cette base URL à la vue, afin qu’elle puisse construire
     *     les chemins vers les ressources et liens internes.
     */
    public function index(): void
    {
        // Base URL du front controller (ex. "/site_carte_interactive_refacto/public")
        // utilisée par la vue pour générer des URLs relatives correctes.
        $base = $this->baseUrl();

        // Rendu de la vue "PrivacyPolicy" avec les données minimales nécessaires.
        $this->render('PrivacyPolicy', [
            'base' => $base,
        ]);
    }
}
