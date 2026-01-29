<?php
// src/App/Controllers/ParentCompany.php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use Throwable;
use App\Security\Auth;
use App\Support\GeoClient;

/**
 * Fiche publique d’une maison mère (similaire à Company, avec géocodage sur l’adresse).
 */
final class ParentCompany extends BaseController
{
    public function show(): void
    {
        Auth::requireLogin();

        $pdo  = $this->pdo();
        $base = $this->baseUrl();

        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            \http_response_code(404);
            echo 'Maison mère non trouvée';
            return;
        }

        $stmt = $pdo->prepare("\n            SELECT parent_id, parent_name, address, city, postal_code, phone, email, website, notes\n            FROM parent_companies\n            WHERE parent_id = :id\n            LIMIT 1\n        ");
        $stmt->execute([':id' => $id]);
        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$parent) {
            \http_response_code(404);
            echo 'Maison mère non trouvée';
            return;
        }

        // Entreprises associées (nom + ville)
        $cStmt = $pdo->prepare("\n            SELECT c_id, c_name, c_city\n            FROM companies\n            WHERE fk_parent_id = :id\n            ORDER BY c_name\n        ");
        $cStmt->execute([':id' => $id]);
        $companies = $cStmt->fetchAll(PDO::FETCH_ASSOC);

        $fullAddress = \trim(
            \trim((string)($parent['address'] ?? '')) . ', ' .
            \trim((string)($parent['postal_code'] ?? '')) . ' ' .
            \trim((string)($parent['city'] ?? '')) . ', France',
            " ,"
        );

        // Géocodage de secours
        $lat = null;
        $lng = null;
        if ($fullAddress !== '') {
            try {
                $g = GeoClient::geocodeStructured(
                    (string)($parent['address'] ?? ''),
                    (string)($parent['city'] ?? ''),
                    (string)($parent['postal_code'] ?? ''),
                    'France'
                );
                if ((!$g || empty($g['lat']) || empty($g['lng'])) && $fullAddress !== '') {
                    $g = GeoClient::geocodeFree($fullAddress);
                }
                if ($g && isset($g['lat'], $g['lng'])) {
                    $lat = (float)$g['lat'];
                    $lng = (float)$g['lng'];
                }
            } catch (Throwable $e) {
                // pas de coords => pas de carte
            }
        }

        $destination = ($lat !== null && $lng !== null)
            ? ($lat . ',' . $lng)
            : $fullAddress;

        $gmapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . \rawurlencode($destination);

        $websiteUrl   = $this->normalizeWebsite($parent['website'] ?? null);
        $websiteLabel = $websiteUrl ? $this->prettyUrlText($websiteUrl, 64) : null;

        $this->render('ParentCompany', [
            'base'         => $base,
            'parent'       => $parent,
            'companies'    => $companies,
            'lat'          => $lat,
            'lng'          => $lng,
            'gmapsUrl'     => $gmapsUrl,
            'websiteUrl'   => $websiteUrl,
            'websiteLabel' => $websiteLabel,
            'fullAddress'  => $fullAddress,
        ]);
    }

    private function normalizeWebsite(?string $url): ?string
    {
        if ($url === null) return null;
        $url = \trim($url);
        if ($url === '') return null;
        if (!\preg_match('~^https?://~i', $url)) {
            $url = 'https://' . \ltrim($url, '/');
        }
        return \filter_var($url, \FILTER_VALIDATE_URL) ? $url : null;
    }

    private function prettyUrlText(?string $url, int $max = 64): string
    {
        if ($url === null) {
            return '';
        }
        $parts = \parse_url($url);
        $host  = $parts['host'] ?? '';
        $path  = $parts['path'] ?? '';
        $text  = \rtrim($host . $path, '/');
        if (\strlen($text) > $max) {
            $text = \substr($text, 0, $max - 1) . '…';
        }
        return $text;
    }
}
