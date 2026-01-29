<?php
// site_carte_interactive_refacto/src/App/Controllers/LegalNotice.php
declare(strict_types=1);

namespace App\Controllers;

/**
 * Contrôleur de la page des mentions légales.
 *
 * Rôle :
 * - Fournir à la vue "LegalNotice" les données minimales nécessaires à l’affichage
 *   (principalement la base URL et la date de dernière mise à jour).
 *
 * Notes d’implémentation :
 * - Pas d’accès base de données ici : le contenu de la page est statique
 *   et maintenu dans la vue correspondante.
 * - Ce contrôleur reste volontairement léger pour conserver les mentions
 *   légales faciles à maintenir côté contenu (vue) sans logique métier.
 */
final class LegalNotice extends BaseController
{
    /**
     * Affiche la page des mentions légales.
     *
     * Pipeline :
     *  1. Récupère la base URL pour permettre à la vue de générer des liens / assets
     *     indépendamment du sous-répertoire de déploiement.
     *  2. Calcule une date de "dernière mise à jour" (ici la date du jour, mais
     *     la vue peut être ajustée si on souhaite une date figée / configurable).
     *  3. Passe ces données à la vue "LegalNotice" pour le rendu HTML.
     */
    public function index(): void
    {
        // Base URL utilisée pour les liens et assets dans la vue
        // Exemple : "/site_carte_interactive_refacto/public"
        $base = $this->baseUrl();

        // Date de dernière mise à jour affichée dans le contenu
        // Actuellement : date courante. Si besoin de figer cette date, on pourra
        // la remplacer par une constante / config plutôt que par date().
        $lastUpdate = \date('d/m/Y');

        // Rendu de la vue LegalNotice avec les variables nécessaires.
        // La vue se charge de la structure et du contenu réglementaire.
        $this->render('LegalNotice', [
            'base'       => $base,
            'lastUpdate' => $lastUpdate,
        ]);
    }
}
