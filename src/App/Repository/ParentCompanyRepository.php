<?php
// src/App/Repository/ParentCompanyRepository.php
declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Repository dédié aux maisons mères (table parent_companies).
 * Centralise les opérations CRUD et les réassignations d’entreprises associées.
 */
final class ParentCompanyRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Retourne l’ensemble des maisons mères avec le nombre d’entreprises liées.
     *
     * @return array<int,array<string,mixed>>
     */
    public function findAllWithStats(): array
    {
        $sql = "
            SELECT
                pc.parent_id,
                pc.parent_name,
                pc.address,
                pc.city,
                pc.postal_code,
                pc.phone,
                pc.email,
                pc.website,
                pc.notes,
                COUNT(c.c_id) AS company_count
            FROM parent_companies pc
            LEFT JOIN companies c ON c.fk_parent_id = pc.parent_id
            GROUP BY pc.parent_id
            ORDER BY pc.parent_name
        ";

        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findWithStatsPaginated(int $limit, int $offset): array
    {
        $sql = "
            SELECT
                pc.parent_id,
                pc.parent_name,
                pc.address,
                pc.city,
                pc.postal_code,
                pc.phone,
                pc.email,
                pc.website,
                pc.notes,
                COUNT(c.c_id) AS company_count
            FROM parent_companies pc
            LEFT JOIN companies c ON c.fk_parent_id = pc.parent_id
            GROUP BY pc.parent_id
            ORDER BY pc.parent_name
            LIMIT :lim OFFSET :off
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countAll(): int
    {
        return (int)$this->pdo->query("SELECT COUNT(*) FROM parent_companies")->fetchColumn();
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT parent_id, parent_name, address, city, postal_code, phone, email, website, notes
            FROM parent_companies
            WHERE parent_id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function getCompaniesForParent(int $id): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                c.c_id,
                c.c_name,
                c.c_city,
                c.c_postal_code,
                c.c_phone,
                c.c_email,
                t.typo_name
            FROM companies c
            LEFT JOIN typologies t ON t.typo_id = c.fk_typology_id
            WHERE c.fk_parent_id = :id
            ORDER BY c.c_name
        ");
        $stmt->execute([':id' => $id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO parent_companies (
                parent_name, address, city, postal_code, phone, email, website, notes
            ) VALUES (
                :name, :address, :city, :postal_code, :phone, :email, :website, :notes
            )
        ");
        $stmt->execute([
            ':name'        => $data['parent_name'],
            ':address'     => $data['address'],
            ':city'        => $data['city'],
            ':postal_code' => $data['postal_code'],
            ':phone'       => $data['phone'],
            ':email'       => $data['email'],
            ':website'     => $data['website'],
            ':notes'       => $data['notes'],
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE parent_companies
            SET parent_name = :name,
                address     = :address,
                city        = :city,
                postal_code = :postal_code,
                phone       = :phone,
                email       = :email,
                website     = :website,
                notes       = :notes
            WHERE parent_id = :id
        ");
        $stmt->execute([
            ':name'        => $data['parent_name'],
            ':address'     => $data['address'],
            ':city'        => $data['city'],
            ':postal_code' => $data['postal_code'],
            ':phone'       => $data['phone'],
            ':email'       => $data['email'],
            ':website'     => $data['website'],
            ':notes'       => $data['notes'],
            ':id'          => $id,
        ]);

        // Synchronise la colonne dénormalisée utilisée à certains endroits.
        $sync = $this->pdo->prepare("
            UPDATE companies
            SET c_parent_name = :name
            WHERE fk_parent_id = :id
        ");
        $sync->execute([
            ':name' => $data['parent_name'],
            ':id'   => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM parent_companies WHERE parent_id = :id");
        $stmt->execute([':id' => $id]);
    }

    public function countCompanies(int $id): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM companies WHERE fk_parent_id = :id");
        $stmt->execute([':id' => $id]);

        return (int)$stmt->fetchColumn();
    }

    public function reassignCompanies(int $fromId, ?int $toId, ?string $targetName): void
    {
        if ($toId === null) {
            $stmt = $this->pdo->prepare("
                UPDATE companies
                SET fk_parent_id = NULL,
                    c_parent_name = NULL
                WHERE fk_parent_id = :from
            ");
            $stmt->execute([':from' => $fromId]);
            return;
        }

        $stmt = $this->pdo->prepare("
            UPDATE companies
            SET fk_parent_id = :to,
                c_parent_name = :target_name
            WHERE fk_parent_id = :from
        ");
        $stmt->execute([
            ':to'          => $toId,
            ':target_name' => $targetName,
            ':from'        => $fromId,
        ]);
    }
}
