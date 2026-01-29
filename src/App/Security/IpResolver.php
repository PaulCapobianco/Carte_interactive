<?php
// site_carte_interactive_refacto/src/App/Security/IpResolver.php
declare(strict_types=1);

namespace App\Security;

final class IpResolver
{
    private const ENV_TRUE = ['1', 'true', 'yes', 'on'];

    public static function loadAllowedCidrs(): ?array
    {
        $raw = self::env('ALLOWED_CIDRS');
        if ($raw === null) {
            return null;
        }
        $parts = \preg_split('/[;,]+/', $raw) ?: [];
        $parts = \array_map('trim', $parts);
        $parts = \array_filter($parts, static fn($v) => $v !== '');
        return $parts ?: null;
    }

    public static function loadTrustedProxies(): array
    {
        $raw = self::env('TRUSTED_PROXIES');
        if ($raw === null) {
            return [];
        }
        $parts = \preg_split('/[;,]+/', $raw) ?: [];
        $parts = \array_map('trim', $parts);
        return \array_filter($parts, static fn($v) => $v !== '');
    }

    public static function loadDebugIpBlock(): bool
    {
        $raw = self::env('DEBUG_IP_BLOCK');
        if ($raw === null) {
            return false;
        }
        return \in_array(\strtolower($raw), self::ENV_TRUE, true);
    }

    public static function resolveClientIp(array $trustedProxies): string
    {
        $clientIp = \trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $xffOrig  = (string) ($_SERVER['HTTP_X_ORIGINAL_FORWARDED_FOR'] ?? '');
        $xffRaw   = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        $xriRaw   = (string) ($_SERVER['HTTP_X_REAL_IP'] ?? '');

        if ($clientIp !== '' && $trustedProxies && self::ipInCidrs($clientIp, $trustedProxies)) {
            $pick = static function (string $csv): ?string {
                if ($csv === '') {
                    return null;
                }
                $parts = \array_map('trim', \explode(',', $csv));
                foreach ($parts as $p) {
                    if (\filter_var($p, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4)) {
                        return $p;
                    }
                }
                foreach ($parts as $p) {
                    if (\filter_var($p, \FILTER_VALIDATE_IP)) {
                        return $p;
                    }
                }
                return null;
            };

            $picked = $pick($xffOrig) ?? $pick($xffRaw);
            if (!$picked && $xriRaw && \filter_var($xriRaw, \FILTER_VALIDATE_IP)) {
                $picked = $xriRaw;
            }
            if ($picked) {
                $clientIp = $picked;
            }
        }

        return $clientIp !== '' ? $clientIp : 'unknown';
    }

    public static function ipInCidrs(string $ip, array $cidrs): bool
    {
        $ipBin = @\inet_pton($ip);
        if ($ipBin === false) {
            return false;
        }
        $ipLen = \strlen($ipBin);

        foreach ($cidrs as $cidr) {
            $cidr = \trim((string) $cidr);
            if ($cidr === '') {
                continue;
            }
            if (\strpos($cidr, '/') === false) {
                if (\strcasecmp($ip, $cidr) === 0) {
                    return true;
                }
                continue;
            }
            [$subnet, $maskBitsStr] = \explode('/', $cidr, 2);
            $subnetBin = @\inet_pton($subnet);
            if ($subnetBin === false || \strlen($subnetBin) !== $ipLen) {
                continue;
            }
            $maskBits = (int) $maskBitsStr;
            $maxBits  = $ipLen * 8;
            if ($maskBits < 0 || $maskBits > $maxBits) {
                continue;
            }
            $fullBytes = intdiv($maskBits, 8);
            $remainder = $maskBits % 8;
            if ($fullBytes > 0 && \substr($ipBin, 0, $fullBytes) !== \substr($subnetBin, 0, $fullBytes)) {
                continue;
            }
            if ($remainder === 0) {
                return true;
            }
            $maskByte = \chr((~((1 << (8 - $remainder)) - 1)) & 0xFF);
            if ((\ord($ipBin[$fullBytes]) & \ord($maskByte)) === (\ord($subnetBin[$fullBytes]) & \ord($maskByte))) {
                return true;
            }
        }
        return false;
    }

    public static function isIPv4(string $ip): bool
    {
        return (bool) \filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4);
    }

    public static function isIPv6(string $ip): bool
    {
        return (bool) \filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6);
    }

    private static function env(string $key): ?string
    {
        $val = $_ENV[$key] ?? \getenv($key);
        if (!\is_string($val)) {
            return null;
        }
        $val = \trim($val);
        return $val !== '' ? $val : null;
    }
}
