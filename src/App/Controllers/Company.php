<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Company\ShowController;

final class Company extends BaseController
{
    public function show(): void
    {
        (new ShowController())->show();
    }
}
