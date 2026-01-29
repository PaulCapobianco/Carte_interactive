<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Companies;

use App\Support\Flash;
use PDO;
use Throwable;

final class BulkController extends CompaniesBaseController
{
    public function handle(string $action): void
    {
        switch ($action) {
            case 'bulk_reassign':
                $this->handleBulkReassign();
                return;
            case 'bulk_delete':
                $this->handleBulkDelete();
                return;
            case 'reassign_typology_quick':
                $this->handleQuickTypology();
                return;
        }

        Flash::set('error', 'Action de masse inconnue.');
        $this->redirectWithFilters($this->listUrl());
    }

    private function handleBulkReassign(): void
    {
        $pdo = $this->pdo();
        $ids = $this->extractSelectedIds($_POST['selected_ids'] ?? null);
        $newTypology = (int)($_POST['new_typology'] ?? 0);

        if (!$ids) {
            Flash::set('error', 'Sélectionnez au moins une entreprise.');
            $this->redirectWithFilters($this->listUrl());
        }
        if ($newTypology <= 0 || !$this->typologyExists($pdo, $newTypology)) {
            Flash::set('error', 'Choisissez une typologie valide.');
            $this->redirectWithFilters($this->listUrl());
        }
        if (\count($ids) > 500) {
            Flash::set('error', 'Limite de sélection dépassée (max 500).');
            $this->redirectWithFilters($this->listUrl());
        }

        try {
            $pdo->beginTransaction();
            $placeholders = \implode(',', \array_fill(0, \count($ids), '?'));
            $stmt = $pdo->prepare("UPDATE companies SET fk_typologie_id = ? WHERE c_id IN ($placeholders)");
            $stmt->execute(\array_merge([$newTypology], $ids));
            $pdo->commit();
            Flash::set('ok', 'Entreprises réassignées (' . \count($ids) . ').');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('error', 'Réassignation de masse impossible.');
        }

        $this->redirectWithFilters($this->listUrl());
    }

    private function handleBulkDelete(): void
    {
        $pdo = $this->pdo();
        $ids = $this->extractSelectedIds($_POST['selected_ids'] ?? null);

        if (!$ids) {
            Flash::set('error', 'Sélectionnez au moins une entreprise à supprimer.');
            $this->redirectWithFilters($this->listUrl());
        }
        if (\count($ids) > 500) {
            Flash::set('error', 'Limite de sélection dépassée (max 500).');
            $this->redirectWithFilters($this->listUrl());
        }

        try {
            $pdo->beginTransaction();
            $placeholders = \implode(',', \array_fill(0, \count($ids), '?'));
            $delContacts = $pdo->prepare("DELETE FROM contacts WHERE fk_c_id IN ($placeholders)");
            $delContacts->execute($ids);

            $delCompanies = $pdo->prepare("DELETE FROM companies WHERE c_id IN ($placeholders)");
            $delCompanies->execute($ids);
            $pdo->commit();

            Flash::set('ok', 'Entreprises supprimées (' . $delCompanies->rowCount() . ').');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('error', 'Suppression groupée impossible.');
        }

        $this->redirectWithFilters($this->listUrl());
    }

    private function handleQuickTypology(): void
    {
        $pdo = $this->pdo();
        $from = (int)($_POST['from_typology'] ?? 0);
        $to   = (int)($_POST['to_typology'] ?? 0);

        if (
            $from <= 0 ||
            $to <= 0 ||
            $from === $to ||
            !$this->typologyExists($pdo, $from) ||
            !$this->typologyExists($pdo, $to)
        ) {
            Flash::set('error', 'Paramètres de réassignation de typologie invalides.');
            $this->redirectWithFilters($this->listUrl());
        }

        $stmt = $pdo->prepare("UPDATE companies SET fk_typologie_id = :to WHERE fk_typologie_id = :from");
        $stmt->execute([':to' => $to, ':from' => $from]);

        Flash::set('ok', 'Réassignation de typologie effectuée (' . $stmt->rowCount() . ' entreprises).');
        $this->redirectWithFilters($this->listUrl());
    }

    /**
     * @param mixed $rawIds
     * @return int[]
     */
    private function extractSelectedIds(mixed $rawIds): array
    {
        if (!\is_array($rawIds)) {
            return [];
        }
        $ids = [];
        foreach ($rawIds as $value) {
            $id = (int)$value;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return \array_values($ids);
    }
}
