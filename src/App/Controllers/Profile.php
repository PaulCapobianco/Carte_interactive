<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Profile\ProfileController;

final class Profile extends BaseController
{
    public function index(): void
    {
        (new ProfileController())->index();
    }
}
