<?php
declare(strict_types=1);

namespace App\Controllers\Admin\ParentCompanies;

use App\Support\Flash;
use PDOException;

final class SaveController extends ParentCompaniesBaseController
{
    public function handle(array $data): void
    {
        $repo = $this->repo();
        $id  = isset($data['parent_id']) ? (int)$data['parent_id'] : 0;
        $payload = $this->extractParentPayload($data);
        $validation = $this->validateParentPayload($payload);

        if ($payload['parent_name'] === null || $payload['parent_name'] === '') {
            Flash::set('error', 'Le nom de la maison mère est obligatoire.');
            $_SESSION['parent_editing'] = $payload + ['parent_id' => $id ?: null];
            $this->redirectToList($id > 0 ? '&edit=' . $id : '');
        }

        if ($validation !== null) {
            Flash::set('error', $validation);
            $_SESSION['parent_editing'] = $payload + ['parent_id' => $id ?: null];
            $this->redirectToList($id > 0 ? '&edit=' . $id : '');
        }

        try {
            if ($id > 0) {
                $repo->update($id, $payload);
                Flash::set('ok', 'Maison mère mise à jour.');
            } else {
                $repo->create($payload);
                Flash::set('ok', 'Maison mère ajoutée.');
            }
            $this->redirectToList();
        } catch (PDOException $e) {
            if (!empty($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1062) {
                Flash::set('error', 'Une maison mère avec ce nom existe déjà.');
            } else {
                Flash::set('error', 'Erreur lors de l’enregistrement : ' . $e->getMessage());
            }
            $_SESSION['parent_editing'] = $payload + ['parent_id' => $id ?: null];
            $this->redirectToList($id > 0 ? '&edit=' . $id : '');
        }
    }
}
