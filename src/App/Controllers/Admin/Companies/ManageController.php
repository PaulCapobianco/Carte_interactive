<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Companies;

use App\Support\Flash;
use App\Support\GeoClient;
use PDO;
use PDOException;

final class ManageController extends CompaniesBaseController
{
    public function create(): void
    {
        $pdo = $this->pdo();
        $companyPayload = $this->normalizeCompanyPayload($_POST);
        $contactPayload = $this->normalizeContactPayload($_POST);

        if (($error = $this->validateCompanyPayload($companyPayload, $pdo)) !== null) {
            Flash::set('error', $error);
            $this->redirectWithFilters($this->listUrl());
        }

        if (($contactError = $this->validateContactPayload(
            $contactPayload['name'],
            $contactPayload['email'],
            $contactPayload['phone']
        )) !== null) {
            Flash::set('error', $contactError);
            $this->redirectWithFilters($this->listUrl());
        }

        $this->performCreate($pdo, $companyPayload, $contactPayload);
    }

    public function update(): void
    {
        $pdo = $this->pdo();
        $companyId = (int)($_POST['c_id'] ?? ($_POST['id'] ?? 0));
        if ($companyId <= 0) {
            Flash::set('error', "Identifiant d’entreprise invalide.");
            $this->redirectWithFilters($this->listUrl());
        }

        $companyStmt = $pdo->prepare("
            SELECT c_id, c_name, fk_typologie_id,
                   c_adress, c_city, c_postal_code,
                   c_phone, c_email, c_website, c_notes,
                   c_latitude, c_longitude,
                   c_activity, c_parent_name, c_commercials,
                   c_reverse_rate, c_is_managed, c_nb_spots
            FROM companies
            WHERE c_id = ?
            LIMIT 1
        ");
        $companyStmt->execute([$companyId]);
        $existing = $companyStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            Flash::set('error', "Entreprise introuvable.");
            $this->redirectWithFilters($this->listUrl());
        }

        $name   = $this->sanitizeCompanyField(\trim((string)($_POST['name'] ?? '')), 120);
        $addr   = GeoClient::normalizeFrenchStreet($this->sanitizeCompanyField(\trim((string)($_POST['address'] ?? '')), 200));
        $city   = $this->sanitizeCompanyField(\trim((string)($_POST['city'] ?? '')), 80);
        $postal = GeoClient::normalizePostalCode($this->sanitizeCompanyField(\trim((string)($_POST['postal'] ?? '')), 6));
        $sid    = (int)($_POST['typology_id'] ?? 0);
        $phone  = $this->sanitizeCompanyField(\trim((string)($_POST['phone'] ?? '')), 30);
        $email  = $this->sanitizeCompanyField(\trim((string)($_POST['email'] ?? '')), 120);
        $site   = $this->sanitizeCompanyField(\trim((string)($_POST['website'] ?? '')), 150);
        $notes  = $this->sanitizeCompanyField(\trim((string)($_POST['notes'] ?? '')), 1500, true);
        $activity    = $this->sanitizeCompanyField(\trim((string)($_POST['activity'] ?? '')), 150);
        $parentName  = $this->sanitizeCompanyField(\trim((string)($_POST['parent_name'] ?? '')), 120);
        $commercials = $this->sanitizeCompanyField(\trim((string)($_POST['commercials'] ?? '')), 200);
        $reverseRateRaw = \str_replace(',', '.', \trim((string)($_POST['reverse_rate'] ?? '')));
        $reverseRate    = $reverseRateRaw !== '' && \is_numeric($reverseRateRaw)
            ? (float)$reverseRateRaw
            : null;
        $isManaged = isset($_POST['is_managed']) && (string)$_POST['is_managed'] !== '0' ? 1 : 0;
        $nbSpots   = (int)($_POST['nb_spots'] ?? 0);
        if ($nbSpots < 0) {
            $nbSpots = 0;
        }

        $this->validateUpdateFields($pdo, $sid, $name, $addr, $city, $postal, $phone, $email, $site, $activity, $parentName, $commercials, $reverseRate, $notes);

        $addressChanged =
            $addr   !== (string)$existing['c_adress'] ||
            $city   !== (string)$existing['c_city'] ||
            $postal !== (string)$existing['c_postal_code'];

        $latVal      = $existing['c_latitude'] !== null ? (float)$existing['c_latitude'] : null;
        $lngVal      = $existing['c_longitude'] !== null ? (float)$existing['c_longitude'] : null;
        $geocodeNote = '';

        if ($addressChanged) {
            $latVal = $lngVal = null;
            try {
                $g = GeoClient::geocodeStructured($addr, $city, $postal, 'France');
                if (!$g) {
                    $full = \trim($addr . ', ' . $postal . ' ' . $city . ', France', " ,");
                    if ($full !== '') {
                        $g = GeoClient::geocodeFree($full);
                    }
                }
                if (!$g && $postal !== '' && $city !== '') {
                    $g = GeoClient::geocodeFree($postal . ' ' . $city . ', France');
                }
                if (!$g && $city !== '') {
                    $g = GeoClient::geocodeFree($city . ', France');
                }
                if ($g && isset($g['lat'], $g['lng'])) {
                    $latVal = $this->normCoord($g['lat'], 'lat');
                    $lngVal = $this->normCoord($g['lng'], 'lng');
                    if ($latVal !== null && $lngVal !== null) {
                        $dn = \trim((string)($g['display_name'] ?? ''));
                        $geocodeNote = $dn
                            ? ' (géocodé comme : ' . \htmlspecialchars($dn) . ')'
                            : ' (coordonnées géocodées)';
                    } else {
                        $latVal = $lngVal = null;
                    }
                }
            } catch (\Throwable) {
                $latVal = $lngVal = null;
            }
        }

        $contactsPost = $this->normalizeContactsPayload($_POST);
        $contactError = $this->validateContactsInput($contactsPost);
        if ($contactError !== null) {
            Flash::set('error', $contactError);
            $this->redirectWithFilters($this->listUrl());
        }

        try {
            $pdo->beginTransaction();

            [$parentId, $parentLabel] = $this->resolveParentCompany($pdo, $parentName);

            $upd = $pdo->prepare("
                UPDATE companies
                SET c_name        = :name,
                    c_adress      = :addr,
                    c_city        = :city,
                    c_postal_code = :postal,
                    c_phone       = :phone,
                    c_email       = :email,
                    c_website     = :site,
                    c_notes       = :notes,
                    c_latitude    = :lat,
                    c_longitude   = :lng,
                    fk_typologie_id = :sid,
                    fk_parent_id  = :parent_id,
                    c_activity    = :activity,
                    c_parent_name = :parent_name,
                    c_commercials = :commercials,
                    c_reverse_rate= :reverse_rate,
                    c_is_managed  = :is_managed,
                    c_nb_spots    = :nb_spots
                WHERE c_id = :id
            ");
            $upd->execute([
                ':name'        => $name,
                ':addr'        => $addr,
                ':city'        => $city,
                ':postal'      => $postal,
                ':phone'       => $phone !== '' ? $phone : null,
                ':email'       => $email !== '' ? $email : null,
                ':site'        => $site   !== '' ? $site   : null,
                ':notes'       => $notes  !== '' ? $notes  : null,
                ':lat'         => $latVal,
                ':lng'         => $lngVal,
                ':sid'         => $sid,
                ':parent_id'   => $parentId,
                ':activity'    => $activity !== '' ? $activity : null,
                ':parent_name' => $parentLabel,
                ':commercials' => $commercials !== '' ? $commercials : null,
                ':reverse_rate'=> $reverseRate,
                ':is_managed'  => $isManaged,
                ':nb_spots'    => $nbSpots,
                ':id'          => $companyId,
            ]);

            $this->syncContacts($pdo, $companyId, $contactsPost, $this->currentUserId());

            $pdo->commit();

            $msg = 'Entreprise mise à jour.';
            if ($geocodeNote !== '') {
                $msg .= ' ' . $geocodeNote;
            }
            if ($addressChanged && ($latVal === null || $lngVal === null)) {
                $msg .= ' (⚠ géoloc. non trouvée — la fiche tentera de la renseigner automatiquement à l’ouverture si l’adresse est suffisante).';
            }
            Flash::set('ok', $msg);
            $this->redirectWithFilters($this->listUrl());
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('error', 'Erreur lors de la mise à jour de l’entreprise : ' . $e->getMessage());
            $this->redirectWithFilters($this->listUrl());
        }
    }

    public function delete(): void
    {
        $pdo = $this->pdo();
        $cid = (int)($_POST['c_id'] ?? 0);
        if ($cid > 0) {
            $delContacts = $pdo->prepare("DELETE FROM contacts WHERE fk_c_id = ?");
            $delContacts->execute([$cid]);

            $del = $pdo->prepare("DELETE FROM companies WHERE c_id = ?");
            $del->execute([$cid]);

            Flash::set('ok', 'Entreprise supprimée.');
        }
        $this->redirectWithFilters($this->listUrl());
    }

    private function performCreate(PDO $pdo, array $companyPayload, array $contactPayload): void
    {
        $name        = $companyPayload['name'];
        $addr        = $companyPayload['address'];
        $city        = $companyPayload['city'];
        $postal      = $companyPayload['postal'];
        $sid         = $companyPayload['typology_id'];
        $phone       = $companyPayload['phone'];
        $email       = $companyPayload['email'];
        $site        = $companyPayload['website'];
        $notes       = $companyPayload['notes'];
        $activity    = $companyPayload['activity'];
        $parentName  = $companyPayload['parent_name'];
        $commercials = $companyPayload['commercials'];
        $reverseRate = $companyPayload['reverse_rate'];
        $isManaged   = $companyPayload['is_managed'];
        $nbSpots     = $companyPayload['nb_spots'];
        $co_name     = $contactPayload['name'];
        $co_email    = $contactPayload['email'];
        $co_phone    = $contactPayload['phone'];

        $latVal = null;
        $lngVal = null;
        $geocodeNote = '';

        try {
            $g = GeoClient::geocodeStructured($addr, $city, $postal, 'France');
            if (!$g) {
                $full = \trim($addr . ', ' . $postal . ' ' . $city . ', France', " ,");
                if ($full !== '') {
                    $g = GeoClient::geocodeFree($full);
                }
            }
            if (!$g && $postal !== '' && $city !== '') {
                $g = GeoClient::geocodeFree($postal . ' ' . $city . ', France');
            }
            if (!$g && $city !== '') {
                $g = GeoClient::geocodeFree($city . ', France');
            }
            if ($g && isset($g['lat'], $g['lng'])) {
                $latVal = $this->normCoord($g['lat'], 'lat');
                $lngVal = $this->normCoord($g['lng'], 'lng');
                if ($latVal !== null && $lngVal !== null) {
                    $dn = \trim((string)($g['display_name'] ?? ''));
                    $geocodeNote = $dn
                        ? ' (géocodé comme : ' . \htmlspecialchars($dn) . ')'
                        : ' (coordonnées géocodées)';
                } else {
                    $latVal = $lngVal = null;
                }
            }
        } catch (\Throwable) {
            $latVal = $lngVal = null;
        }

        try {
            $pdo->beginTransaction();

            [$parentId, $parentLabel] = $this->resolveParentCompany($pdo, $parentName);

            $stmt = $pdo->prepare(
                "INSERT INTO companies (
                   c_name,
                   c_adress,
                   c_city,
                   c_postal_code,
                   c_phone,
                   c_email,
                   c_website,
                   c_notes,
                   c_latitude,
                   c_longitude,
                   fk_typologie_id,
                   fk_parent_id,
                   c_activity,
                   c_parent_name,
                   c_commercials,
                   c_reverse_rate,
                   c_is_managed,
                   c_nb_spots
                 )
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            );
            $stmt->execute([
                $name,
                $addr,
                $city,
                $postal,
                $phone,
                $email,
                $site,
                $notes,
                $latVal,
                $lngVal,
                $sid,
                $parentId,
                $activity !== '' ? $activity : null,
                $parentLabel,
                $commercials !== '' ? $commercials : null,
                $reverseRate,
                $isManaged,
                $nbSpots,
            ]);

            $companyId = (int)$pdo->lastInsertId();

            if ($co_name !== '' || $co_email !== '' || $co_phone !== '') {
                if ($co_name === '') {
                    $co_name = 'Contact principal';
                }
                $stmtCo = $pdo->prepare(
                    "INSERT INTO contacts (co_full_name, co_email, co_phone, fk_c_id)
                     VALUES (?,?,?,?)"
                );
                $stmtCo->execute([
                    $co_name,
                    $co_email !== '' ? $co_email : null,
                    $co_phone !== '' ? $co_phone : null,
                    $companyId,
                ]);
            }

            $pdo->commit();

            $msg = 'Entreprise ajoutée.';
            if ($geocodeNote !== '') {
                $msg .= $geocodeNote . ' ';
            }
            if ($latVal === null || $lngVal === null) {
                $msg .= ' (⚠ géoloc. non trouvée — la fiche tentera de la renseigner automatiquement à l’ouverture si l’adresse est suffisante).';
            }

            Flash::set('ok', $msg);
            $this->redirectWithFilters($this->listUrl());
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (!empty($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1062) {
                Flash::set('error', "Cette entreprise existe déjà (même nom + ville + code postal).");
                $this->redirectWithFilters($this->listUrl());
            }
            Flash::set('error', 'Erreur : ' . $e->getMessage());
            $this->redirectWithFilters($this->listUrl());
        }
    }

    private function validateUpdateFields(
        PDO $pdo,
        int $sid,
        string $name,
        string $addr,
        string $city,
        string $postal,
        string $phone,
        string $email,
        string $site,
        string $activity,
        string $parentName,
        string $commercials,
        ?float $reverseRate,
        string $notes
    ): void {
        if ($name === '' || $addr === '' || $city === '' || $postal === '' || $sid === 0) {
            Flash::set('error', "Nom, adresse, ville, code postal et typologie sont obligatoires.");
            $this->redirectWithFilters($this->listUrl());
        }
        if (!$this->isValidCompanyName($name)) {
            Flash::set('error', "Nom d’entreprise invalide (2-120 caractères).");
            $this->redirectWithFilters($this->listUrl());
        }
        if (!$this->isValidAddress($addr)) {
            Flash::set('error', "Adresse invalide.");
            $this->redirectWithFilters($this->listUrl());
        }
        if (!$this->isValidCity($city)) {
            Flash::set('error', "Ville invalide.");
            $this->redirectWithFilters($this->listUrl());
        }
        if (!$this->isValidPostal($postal)) {
            Flash::set('error', "Code postal invalide (5 chiffres).");
            $this->redirectWithFilters($this->listUrl());
        }
        if (!$this->typologyExists($pdo, $sid)) {
            Flash::set('error', "Typologie introuvable.");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($phone !== '' && !$this->isValidPhoneNumber($phone)) {
            Flash::set('error', "Téléphone invalide.");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($email !== '' && !$this->isValidEmail($email)) {
            Flash::set('error', "Email principal invalide.");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($site !== '' && !$this->isValidUrl($site)) {
            Flash::set('error', "Site web invalide.");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($activity !== '' && mb_strlen($activity) > 150) {
            Flash::set('error', "Champ activité trop long.");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($parentName !== '' && mb_strlen($parentName) > 120) {
            Flash::set('error', "Maison mère trop longue.");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($commercials !== '' && mb_strlen($commercials) > 200) {
            Flash::set('error', "Libellé commerciaux trop long.");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($reverseRate !== null && ($reverseRate < 0 || $reverseRate > 100)) {
            Flash::set('error', "Taux de reversement invalide (0-100).");
            $this->redirectWithFilters($this->listUrl());
        }
        if ($notes !== '' && mb_strlen($notes) > 1500) {
            Flash::set('error', "Notes trop longues (max 1500 caractères).");
            $this->redirectWithFilters($this->listUrl());
        }
    }

    private function syncContacts(PDO $pdo, int $companyId, array $rows, int $actorId): void
    {
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $contactId = isset($row['id']) ? (int)$row['id'] : 0;
            $cName     = $this->sanitizeCompanyField(\trim((string)($row['name']  ?? '')), 120);
            $cEmail    = $this->sanitizeCompanyField(\trim((string)($row['email'] ?? '')), 120);
            $cPhone    = $this->sanitizeCompanyField(\trim((string)($row['phone'] ?? '')), 30);
            $allEmpty  = ($cName === '' && $cEmail === '' && $cPhone === '');

            if ($contactId > 0) {
                if ($allEmpty) {
                    $del = $pdo->prepare("DELETE FROM contacts WHERE co_id = ? AND fk_c_id = ?");
                    $del->execute([$contactId, $companyId]);
                    if (function_exists('log_action')) {
                        log_action(
                            $pdo,
                            'contact_delete',
                            $actorId ?: null,
                            0,
                            $this->sanitizePlainText($cName, 120),
                            'contact supprimé hors transactions'
                        );
                    }
                } else {
                    $upc = $pdo->prepare(
                        "UPDATE contacts SET co_full_name = :n, co_email = :e, co_phone = :p WHERE co_id = :id AND fk_c_id = :cid"
                    );
                    $upc->execute([
                        ':n'   => $cName,
                        ':e'   => $cEmail !== '' ? $cEmail : null,
                        ':p'   => $cPhone !== '' ? $cPhone : null,
                        ':id'  => $contactId,
                        ':cid' => $companyId,
                    ]);
                }
            } elseif (!$allEmpty) {
                $ins = $pdo->prepare(
                    "INSERT INTO contacts (co_full_name, co_email, co_phone, fk_c_id) VALUES (?,?,?,?)"
                );
                $ins->execute([
                    $cName,
                    $cEmail !== '' ? $cEmail : null,
                    $cPhone !== '' ? $cPhone : null,
                    $companyId,
                ]);
            }
        }
    }
}
