<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Directory\ListController;

final class Directory extends BaseController
{
    public function index(): void
    {
        (new ListController())->index();
    }
}
