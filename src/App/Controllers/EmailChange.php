<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Auth\EmailChangeController;

final class EmailChange
{
    public function resend(): void
    {
        (new EmailChangeController())->resend();
    }
}
