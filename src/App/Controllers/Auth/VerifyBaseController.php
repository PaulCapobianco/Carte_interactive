<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Core\Database;
use PDO;

abstract class VerifyBaseController extends BaseController
{
    protected function pdo(): PDO
    {
        return Database::getConnection();
    }
}
