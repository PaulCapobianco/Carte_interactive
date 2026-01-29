<?php
declare(strict_types=1);

namespace App\Service;

use App\Repository\CompanyRepository;
use App\Support\PlainTextSanitizer;
use PDO;

/**
 * Ancien service (désormais inutilisé) conservé pour compatibilité.
 * Il ne contient plus de logique métier mais reste instanciable.
 */
final class CompanyManager
{
    use PlainTextSanitizer;

    public function __construct(
        private readonly PDO $pdo,
        private readonly CompanyRepository $companyRepo
    ) {
    }
}
