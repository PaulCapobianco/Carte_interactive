<?php
declare(strict_types=1);

namespace App\Controllers\Company;

use App\Controllers\BaseController;

abstract class CompanyBaseController extends BaseController
{
    protected function requireAuth(): void
    {
        \App\Security\Auth::requireLogin();
    }
}
