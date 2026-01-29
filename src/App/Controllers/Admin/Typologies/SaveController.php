<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Typologies;

final class SaveController extends TypologiesBaseController
{
    public function add(string $name): void
    {
        $name = \trim($name);
        if ($name === '') {
            $this->flash('error', "Le nom du typologie est obligatoire.");
            $this->redirectToList();
        }
        if (!$this->isValidTypologyName($name)) {
            $this->flash('error', "Nom de typologie invalide (lettres, chiffres, espaces, 1 à 80 caractères).");
            $this->redirectToList();
        }

        $pdo = $this->pdo();
        $check = $pdo->prepare("SELECT 1 FROM typologies WHERE typo_name = :name LIMIT 1");
        $check->execute([':name' => $name]);
        if ($check->fetch()) {
            $this->flash('error', "Ce typologie existe déjà.");
            $this->redirectToList();
        }

        $stmt = $pdo->prepare("INSERT INTO typologies (typo_name) VALUES (:name)");
        $stmt->execute([':name' => $name]);

        if (function_exists('log_action')) {
            log_action($pdo, 'typology_add', $this->currentUserId(), 0, '', $name);
        }

        $this->flash('ok', "Typologie « {$name} » ajoutée.");
        $this->redirectToList();
    }
}
