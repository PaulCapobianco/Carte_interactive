<?php
declare(strict_types=1);

namespace App\Controllers\Company;

use App\Support\GeoClient;
use PDO;
use Throwable;

final class ShowController extends CompanyBaseController
{
    public function show(): void
    {
        $this->requireAuth();

        $pdo  = $this->pdo();
        $base = $this->baseUrl();

        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            \http_response_code(404);
            echo 'Entreprise non trouvée';
            return;
        }

        $company = $this->fetchCompany($pdo, $id);
        if (!$company) {
            \http_response_code(404);
            echo 'Entreprise non trouvée';
            return;
        }

        $contacts     = $this->fetchContacts($pdo, $id);
        $websiteUrl   = $this->normalizeWebsite($company['c_website'] ?? null);
        $websiteLabel = $websiteUrl ? $this->prettyUrlText($websiteUrl, 64) : null;

        $fullAddress = \trim(
            \trim((string)($company['c_adress'] ?? '')) . ', ' .
            \trim((string)($company['c_postal_code'] ?? '')) . ' ' .
            \trim((string)($company['c_city'] ?? '')) . ', France',
            " ,"
        );

        [$lat, $lng] = $this->resolveCoordinates($company, $fullAddress);

        $destination = ($lat !== null && $lng !== null)
            ? ($lat . ',' . $lng)
            : $fullAddress;
        $gmapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . \rawurlencode($destination);

        $this->render('Company', [
            'base'         => $base,
            'company'      => $company,
            'contacts'     => $contacts,
            'lat'          => $lat,
            'lng'          => $lng,
            'gmapsUrl'     => $gmapsUrl,
            'websiteUrl'   => $websiteUrl,
            'websiteLabel' => $websiteLabel,
            'fullAddress'  => $fullAddress,
        ]);
    }

    private function fetchCompany(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare("
            SELECT 
                c.c_id,
                c.c_name,
                c.c_adress,
                c.c_city,
                c.c_postal_code,
                c.c_phone,
                c.c_email,
                c.c_website,
                c.c_notes,
                c.c_latitude,
                c.c_longitude,
                c.c_commercials,
                c.c_reverse_rate,
                c.c_is_managed,
                c.c_nb_spots,
                s.typo_name AS typology,
                pc.parent_id AS parent_id,
                pc.parent_name
            FROM companies c
            LEFT JOIN typologies s ON s.typo_id = c.fk_typologie_id
            LEFT JOIN parent_companies pc ON pc.parent_id = c.fk_parent_id
            WHERE c.c_id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $company = $stmt->fetch(PDO::FETCH_ASSOC);
        return $company ?: null;
    }

    private function fetchContacts(PDO $pdo, int $companyId): array
    {
        $cts = $pdo->prepare("
            SELECT co_full_name, co_phone, co_email
            FROM contacts
            WHERE fk_c_id = ?
            ORDER BY co_full_name
        ");
        $cts->execute([$companyId]);
        return $cts->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function resolveCoordinates(array $company, string $fullAddress): array
    {
        $lat = $this->normalizeCoord($company['c_latitude'] ?? null, 'lat');
        $lng = $this->normalizeCoord($company['c_longitude'] ?? null, 'lng');

        if ($lat === null || $lng === null) {
            try {
                $g = GeoClient::geocodeStructured(
                    (string)($company['c_adress'] ?? ''),
                    (string)($company['c_city'] ?? ''),
                    (string)($company['c_postal_code'] ?? ''),
                    'France'
                );

                if ((!$g || empty($g['lat']) || empty($g['lng'])) && $fullAddress !== '') {
                    $g = GeoClient::geocodeFree($fullAddress);
                }

                if ($g && isset($g['lat'], $g['lng'])) {
                    $lat = $this->normalizeCoord((string)$g['lat'], 'lat');
                    $lng = $this->normalizeCoord((string)$g['lng'], 'lng');
                }
            } catch (Throwable) {
                // ignore
            }
        }

        return [$lat, $lng];
    }

    private function normalizeWebsite(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $url = \trim($url);
        if ($url === '') {
            return null;
        }
        if (!\preg_match('~^https?://~i', $url)) {
            $url = 'https://' . \ltrim($url, '/');
        }
        return \filter_var($url, \FILTER_VALIDATE_URL) ? $url : null;
    }

    private function prettyUrlText(?string $url, int $max = 64): string
    {
        if (!$url) {
            return '';
        }
        $text  = $url;
        $parts = @\parse_url($url);
        if ($parts && isset($parts['host'])) {
            $text = $parts['host'] . ($parts['path'] ?? '');
            $text = \rtrim($text, '/');
        }
        if (\mb_strlen($text) > $max) {
            $text = \mb_substr($text, 0, $max - 1) . '…';
        }
        return $text;
    }

    private function normalizeCoord($value, string $axis): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = \str_replace(',', '.', (string)$value);
        if (!\is_numeric($value)) {
            return null;
        }
        $f = (float)$value;
        if ($axis === 'lat' && ($f < -90 || $f > 90)) {
            return null;
        }
        if ($axis === 'lng' && ($f < -180 || $f > 180)) {
            return null;
        }
        return $f;
    }
}
