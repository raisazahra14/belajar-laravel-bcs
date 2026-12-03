<?php

namespace App\Services;

use Closure;

class WebhookUrlSecurityService
{
    /** @var list<string> */
    private const BLOCKED_HOSTNAMES = [
        'localhost',
        'localhost.localdomain',
        'ip6-localhost',
        'ip6-loopback',
        'broadcasthost',
        'metadata',
        'metadata.google.internal',
        'metadata.goog',
        'instance-data',
        'host.docker.internal',
        'gateway.docker.internal',
    ];

    /** @var list<string> */
    private const BLOCKED_HOST_SUFFIXES = [
        '.localhost',
        '.local',
        '.internal',
        '.localdomain',
        '.home.arpa',
    ];

    /** @var list<string> */
    private const BLOCKED_IPV4_CIDRS = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
    ];

    /** @var list<string> */
    private const BLOCKED_IPV6_CIDRS = [
        '::/128',
        '::1/128',
        'fc00::/7',
        'fe80::/10',
        'ff00::/8',
        '2001:db8::/32',
        '100::/64',
    ];

    public function __construct(private ?Closure $dnsResolver = null) {}

    /**
     * Validasi URL webhook terhadap kebijakan anti-SSRF (skema, kredensial, host terlarang, IP privat/metadata, dan DNS).
     *
     * @return array{allowed: bool, reason: ?string, host: ?string, resolved_ips: list<string>}
     */
    public function validate(string $url): array
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return $this->reject('URL webhook tidak valid.');
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return $this->reject('URL webhook tidak valid.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return $this->reject('URL webhook wajib menggunakan skema HTTP atau HTTPS.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return $this->reject('URL webhook tidak boleh menyertakan kredensial pengguna (user:pass@).');
        }

        $rawHost = (string) ($parts['host'] ?? '');
        if (
            $rawHost === ''
            || str_contains($rawHost, '%')
            || preg_match('/\s/', $rawHost) === 1
            || (str_starts_with($rawHost, '[') !== str_ends_with($rawHost, ']'))
        ) {
            return $this->reject('URL webhook tidak valid.');
        }

        $host = strtolower(rtrim(trim($rawHost, '[]'), '.'));
        if ($host === '') {
            return $this->reject('URL webhook tidak valid.');
        }

        if ($this->allowsPrivateTargets() || in_array($host, $this->normalizedAllowedHosts(), true)) {
            return [
                'allowed' => true,
                'reason' => null,
                'host' => $host,
                'resolved_ips' => [],
            ];
        }

        if ($this->isBlockedHostname($host)) {
            return $this->reject("Host webhook ({$host}) diblokir oleh proteksi SSRF.", $host);
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! $this->isPublicIp($host)) {
                return $this->reject("Alamat IP privat atau tercadang ({$host}) diblokir oleh proteksi SSRF.", $host);
            }

            return [
                'allowed' => true,
                'reason' => null,
                'host' => $host,
                'resolved_ips' => [$host],
            ];
        }

        if (preg_match('/^(?:0x[0-9a-f]+|\d+)(?:\.(?:0x[0-9a-f]+|\d+)){0,3}$/i', $host) === 1) {
            return $this->reject('Format IP numerik tidak standar pada URL webhook diblokir oleh proteksi SSRF.', $host);
        }

        if (! $this->shouldVerifyDns()) {
            return [
                'allowed' => true,
                'reason' => null,
                'host' => $host,
                'resolved_ips' => [],
            ];
        }

        $resolvedIps = $this->resolveHostIps($host);
        if ($resolvedIps === []) {
            if ($this->shouldRequireDnsResolution()) {
                return $this->reject("Host webhook ({$host}) tidak dapat diresolusi melalui DNS.", $host);
            }

            return [
                'allowed' => true,
                'reason' => null,
                'host' => $host,
                'resolved_ips' => [],
            ];
        }

        foreach ($resolvedIps as $resolvedIp) {
            if (! $this->isPublicIp($resolvedIp)) {
                return $this->reject(
                    "Host webhook ({$host}) meresolusi ke alamat IP privat atau tercadang ({$resolvedIp}) yang diblokir oleh proteksi SSRF.",
                    $host,
                    $resolvedIps,
                );
            }
        }

        return [
            'allowed' => true,
            'reason' => null,
            'host' => $host,
            'resolved_ips' => $resolvedIps,
        ];
    }

    public function allowsRedirects(): bool
    {
        return (bool) config('services.webhooks.security.allow_redirects', false);
    }

    public function allowsPrivateTargets(): bool
    {
        return (bool) config('services.webhooks.security.allow_private_targets', false);
    }

    public function shouldVerifyDns(): bool
    {
        $configured = config('services.webhooks.security.verify_dns');
        if (is_bool($configured)) {
            return $configured;
        }

        return ! app()->environment('testing');
    }

    public function shouldRequireDnsResolution(): bool
    {
        $configured = config('services.webhooks.security.require_dns_resolution');
        if (is_bool($configured)) {
            return $configured;
        }

        return app()->environment('production');
    }

    /**
     * Periksa apakah alamat IP adalah alamat publik yang aman (bukan loopback, privat, link-local, atau metadata).
     */
    public function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        $byteLen = strlen($packed);

        if ($byteLen === 16) {
            $v4MappedPrefix = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff";
            $nat64Prefix = "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00";
            $zeroPrefix = str_repeat("\x00", 12);
            $prefix = substr($packed, 0, 12);

            if ($prefix === $v4MappedPrefix || $prefix === $nat64Prefix) {
                $embeddedIpv4 = @inet_ntop(substr($packed, 12, 4));

                return is_string($embeddedIpv4) && $this->isPublicIp($embeddedIpv4);
            }

            if ($prefix === $zeroPrefix) {
                $suffix = substr($packed, 12, 4);
                if ($suffix === "\x00\x00\x00\x00" || $suffix === "\x00\x00\x00\x01") {
                    return false;
                }

                $embeddedIpv4 = @inet_ntop($suffix);

                return is_string($embeddedIpv4) && $this->isPublicIp($embeddedIpv4);
            }

            foreach (self::BLOCKED_IPV6_CIDRS as $cidr) {
                if ($this->ipInCidr($packed, $cidr)) {
                    return false;
                }
            }
        } elseif ($byteLen === 4) {
            foreach (self::BLOCKED_IPV4_CIDRS as $cidr) {
                if ($this->ipInCidr($packed, $cidr)) {
                    return false;
                }
            }
        } else {
            return false;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    private function isBlockedHostname(string $host): bool
    {
        if (in_array($host, self::BLOCKED_HOSTNAMES, true)) {
            return true;
        }

        foreach (self::BLOCKED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function normalizedAllowedHosts(): array
    {
        $hosts = config('services.webhooks.security.allowed_hosts', []);
        if (! is_array($hosts)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $entry): string => strtolower(rtrim(trim((string) $entry, " \t\n\r\0\x0B[]"), '.')),
            $hosts,
        ), static fn (string $entry): bool => $entry !== ''));
    }

    /** @return list<string> */
    private function resolveHostIps(string $host): array
    {
        if ($this->dnsResolver !== null) {
            $ips = ($this->dnsResolver)($host);

            return is_array($ips)
                ? array_values(array_unique(array_filter(array_map(
                    static fn (mixed $ip): string => trim((string) $ip),
                    $ips,
                ), static fn (string $ip): bool => $ip !== '')))
                : [];
        }

        $ips = [];

        if (function_exists('dns_get_record')) {
            $aRecords = @dns_get_record($host, DNS_A);
            if (is_array($aRecords)) {
                foreach ($aRecords as $record) {
                    $ip = trim((string) ($record['ip'] ?? ''));
                    if ($ip !== '') {
                        $ips[] = $ip;
                    }
                }
            }

            $aaaaRecords = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaaRecords)) {
                foreach ($aaaaRecords as $record) {
                    $ipv6 = trim((string) ($record['ipv6'] ?? ''));
                    if ($ipv6 !== '') {
                        $ips[] = $ipv6;
                    }
                }
            }
        }

        if ($ips === [] && function_exists('gethostbynamel')) {
            $resolved = @gethostbynamel($host);
            if (is_array($resolved)) {
                foreach ($resolved as $ip) {
                    $trimmedIp = trim((string) $ip);
                    if ($trimmedIp !== '') {
                        $ips[] = $trimmedIp;
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }

    private function ipInCidr(string $packedIp, string $cidr): bool
    {
        [$subnet, $prefixLengthStr] = explode('/', $cidr, 2);
        $packedSubnet = @inet_pton($subnet);
        if ($packedSubnet === false || strlen($packedSubnet) !== strlen($packedIp)) {
            return false;
        }

        $prefixLength = (int) $prefixLengthStr;
        $byteLen = strlen($packedIp);
        $fullBytes = intdiv($prefixLength, 8);
        $remainingBits = $prefixLength % 8;

        if ($fullBytes > 0 && substr($packedIp, 0, $fullBytes) !== substr($packedSubnet, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0 || $fullBytes >= $byteLen) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($packedIp[$fullBytes]) & $mask) === (ord($packedSubnet[$fullBytes]) & $mask);
    }

    /**
     * @param  list<string>  $resolvedIps
     * @return array{allowed: false, reason: string, host: ?string, resolved_ips: list<string>}
     */
    private function reject(string $reason, ?string $host = null, array $resolvedIps = []): array
    {
        return [
            'allowed' => false,
            'reason' => $reason,
            'host' => $host,
            'resolved_ips' => $resolvedIps,
        ];
    }
}
