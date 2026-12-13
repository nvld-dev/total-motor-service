<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\WebResponse;
use App\Services\FinancialReportService;
use App\Services\Session;
use App\Services\TransactionProblem;

final class FinancialReportController
{
    public function __construct(private readonly string $environment, private readonly Session $session)
    {
    }

    public function index(): void
    {
        $this->session->persistAndClose();
        try {
            $pdo = Database::connect(Database::settings($this->environment));
            WebResponse::json((new FinancialReportService($pdo))->read($_GET));
        } catch (TransactionProblem $error) {
            $message = array_values($error->errors)[0] ?? $error->getMessage();
            WebResponse::json(['message' => $message, 'errors' => $error->errors], $error->status);
        }
    }
}
