<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Typologies;

use App\Support\Flash;
use PDO;
use Throwable;

final class DeleteController extends TypologiesBaseController
{
    public function requestDelete(int $id): void
    {
        $pdo = $this->pdo();
        if ($id <= 0) {
            Flash::set('error', "ID typologie invalide.");
            $this->redirectToList();
        }

        $name = $this->fetchTypologyName($pdo, $id);
        if ($name === null) {
            Flash::set('error', "Typologie introuvable.");
            $this->redirectToList();
        }

        $cnt = $this->countCompanies($pdo, $id);
        if ($cnt === 0) {
            $this->deleteTypology($pdo, $id, $name);
            Flash::set('ok', "Typologie « {$name} » supprimée.");
            $this->redirectToList();
        }

        $other = $pdo->prepare("SELECT typo_id, typo_name FROM typologies WHERE typo_id != :id ORDER BY typo_name ASC");
        $other->execute([':id' => $id]);
        $_SESSION['typology_pending'] = [
            'id'               => $id,
            'name'             => $name,
            'count'            => $cnt,
            'otherTypologies'  => $other->fetchAll(PDO::FETCH_ASSOC),
        ];
        $this->redirectToList();
    }

    public function reassignAndDelete(int $id, int $newId): void
    {
        $pdo = $this->pdo();
        if ($id <= 0 || $newId <= 0 || $newId === $id) {
            Flash::set('error', "Paramètres de réassignation invalides.");
            $this->redirectToList();
        }

        $oldName = $this->fetchTypologyName($pdo, $id);
        $newName = $this->fetchTypologyName($pdo, $newId);
        if ($oldName === null) {
            Flash::set('error', "Typologie à supprimer introuvable.");
            $this->redirectToList();
        }
        if ($newName === null) {
            Flash::set('error', "Typologie de destination introuvable.");
            $this->redirectToList();
        }

        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE companies SET fk_typologie_id = :new WHERE fk_typologie_id = :old")
                ->execute([':new' => $newId, ':old' => $id]);
            $this->deleteTypology($pdo, $id, $oldName);
            $pdo->commit();

            Flash::set('ok', "Typologie « {$oldName} » déplacée vers « {$newName} » puis supprimée.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('error', "Erreur lors de la réassignation/suppression.");
        }
        $this->redirectToList();
    }

    public function deleteAll(int $id, bool $force): void
    {
        if ($id <= 0) {
            Flash::set('error', "ID typologie invalide.");
            $this->redirectToList();
        }
        if (!$force) {
            Flash::set('error', "Confirme explicitement la suppression de toutes les entreprises.");
            $this->redirectToList();
        }

        $pdo = $this->pdo();
        $name = $this->fetchTypologyName($pdo, $id);
        if ($name === null) {
            Flash::set('error', "Typologie introuvable.");
            $this->redirectToList();
        }

        try {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM companies WHERE fk_typologie_id = :id")->execute([':id' => $id]);
            $this->deleteTypology($pdo, $id, $name);
            $pdo->commit();
            Flash::set('ok', "Toutes les entreprises liées et la typologie ont été supprimées.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('error', "Erreur lors de la suppression complète.");
        }
        $this->redirectToList();
    }

    private function fetchTypologyName(PDO $pdo, int $id): ?string
    {
        $stmt = $pdo->prepare("SELECT typo_name FROM typologies WHERE typo_id = :id");
        $stmt->execute([':id' => $id]);
        $name = $stmt->fetchColumn();
        return $name !== false ? (string)$name : null;
    }

    private function countCompanies(PDO $pdo, int $id): int
    {
        $check = $pdo->prepare("SELECT COUNT(*) FROM companies WHERE fk_typologie_id = :id");
        $check->execute([':id' => $id]);
        return (int)$check->fetchColumn();
    }

    private function deleteTypology(PDO $pdo, int $id, string $name): void
    {
        $pdo->prepare("DELETE FROM typologies WHERE typo_id = :id")->execute([':id' => $id]);
        if (function_exists('log_action')) {
            log_action($pdo, 'typology_delete', $this->currentUserId(), 0, $name, '');
        }
    }
}
