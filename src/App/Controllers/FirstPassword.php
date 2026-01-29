<?php
// site_carte_interactive_refacto/src/App/Controllers/FirstPassword.php
declare(strict_types=1);

namespace App\Controllers;

/**
 * Route /set-password : première attribution de mot de passe après invitation admin.
 * On réutilise la logique de Reset en la déléguant.
 */
final class FirstPassword extends BaseController
{
    public function index(): void
    {
        // Indique au contrôleur Reset qu'il s'agit d'une première attribution
        $_GET['first'] = '1';
        $reset = new Reset();
        $reset->index();
    }
}
