<?php

namespace App\Services\Mikrotik;

use App\Models\Router;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class MikrotikSetupScriptGenerator
{
    /**
     * Detect the current machine's public IPv4 address (cached for 5 minutes).
     */
    public function detectPublicIp(): ?string
    {
        if (app()->runningUnitTests()) {
            return null;
        }

        return Cache::remember('callysta:detected_public_ip', 300, static function (): ?string {
            foreach (['https://api.ipify.org', 'https://ifconfig.me/ip'] as $endpoint) {
                try {
                    $response = Http::connectTimeout(3)
                        ->timeout(4)
                        ->get($endpoint);

                    if (! $response->successful()) {
                        continue;
                    }

                    $ip = trim($response->body());
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                        return $ip;
                    }
                } catch (Throwable) {
                    continue;
                }
            }

            return null;
        });
    }

    /**
     * Generate ready-to-paste RouterOS CLI commands tailored to the router type, ports, and allowed IP.
     * Passwords are never rendered in plaintext (safe placeholders are used instead).
     *
     * @return array{
     *     router_type: string,
     *     is_pop: bool,
     *     allowed_address_expr: string,
     *     steps: list<array{step: int, title: string, note: string, command: string}>
     * }
     */
    public function generateForRouter(
        Router $router,
        ?string $allowedIp = null,
        bool $includeUserStep = true,
    ): array {
        $isPop = $router->isPopPppoe();
        $addressArg = $this->formatAddressArg($allowedIp);
        $sshPort = (int) ($router->ssh_port ?: 1010);
        $restPort = (int) ($router->rest_port ?: 1414);
        $certCommonName = $this->sanitizeCertCommonName($router->area_code ?: $router->name ?: 'pop');

        $steps = [];

        if ($isPop) {
            $steps[] = [
                'step' => 1,
                'title' => 'Buat & Sign Sertifikat SSL (RouterOS v7)',
                'note' => 'Jalankan dulu di New Terminal dan tunggu sampai muncul "progress: done" sebelum lanjut ke Tahap 2.',
                'command' => implode("\n", [
                    '/certificate/remove [find name=callysta-rest-ssl]',
                    "/certificate/add name=callysta-rest-ssl common-name={$certCommonName} key-size=2048 days-valid=3650 key-usage=key-cert-sign,crl-sign,digital-signature,key-encipherment,tls-server",
                    '/certificate/sign callysta-rest-ssl',
                ]),
            ];

            $steps[] = [
                'step' => 2,
                'title' => 'Aktifkan Service REST API (www-ssl) & SSH Backup',
                'note' => 'Jalankan setelah sertifikat selesai di-sign. Pastikan port tidak bentrok dengan rule Firewall NAT.',
                'command' => implode("\n", [
                    "/ip/service/set www-ssl disabled=no port={$restPort} certificate=callysta-rest-ssl tls-version=any address={$addressArg}",
                    "/ip/service/set ssh disabled=no port={$sshPort} address={$addressArg}",
                ]),
            ];

            if ($includeUserStep) {
                $userCommands = $this->buildPopUserCommands($router);
                if ($userCommands !== '') {
                    $steps[] = [
                        'step' => 3,
                        'title' => 'Buat User Khusus Read-Only (Opsional, Lebih Aman dari admin)',
                        'note' => 'Lewati tahap ini jika tetap ingin menggunakan user yang sudah ada. Ganti teks password sebelum paste.',
                        'command' => $userCommands,
                    ];
                }
            }

            $steps[] = [
                'step' => count($steps) + 1,
                'title' => 'Verifikasi Sertifikat & Service',
                'note' => 'Pastikan flag sertifikat sudah KAT (Key + Authority + Trusted) dan kedua service aktif.',
                'command' => implode("\n", [
                    '/certificate/print where name=callysta-rest-ssl',
                    '/ip/service/print where name~"ssh|www-ssl"',
                ]),
            ];
        } else {
            // Korporat / Sekolah (Backup-Only) — uses space syntax compatible with BOTH RouterOS v6 & v7!
            $steps[] = [
                'step' => 1,
                'title' => 'Aktifkan Service SSH Backup (Kompatibel RouterOS v6 & v7)',
                'note' => 'Cukup jalankan di New Terminal WinBox. Tidak perlu sertifikat SSL atau REST API.',
                'command' => "/ip service set ssh disabled=no port={$sshPort} address={$addressArg}",
            ];

            if ($includeUserStep) {
                $sshUser = $this->sanitizeUsername((string) ($router->ssh_username ?: 'callysta-backup'));
                if (strtolower($sshUser) !== 'admin') {
                    $steps[] = [
                        'step' => 2,
                        'title' => 'Buat User Khusus Backup SSH (Opsional, Read-Only + Sensitive)',
                        'note' => 'Lewati jika memakai user yang sudah ada. Ganti placeholder password sebelum paste.',
                        'command' => implode("\n", [
                            '/user group add name=callysta-ssh policy=read,sensitive,ssh',
                            "/user add name={$sshUser} group=callysta-ssh password=\"ISI_PASSWORD_SSH_DI_SINI\"",
                        ]),
                    ];
                }
            }

            $steps[] = [
                'step' => count($steps) + 1,
                'title' => 'Verifikasi Service SSH',
                'note' => 'Pastikan ssh tidak disabled, port sesuai, dan Available From berisi IP publik Anda.',
                'command' => '/ip service print where name=ssh',
            ];
        }

        return [
            'router_type' => (string) ($router->router_type ?: Router::TYPE_POP_PPPOE),
            'is_pop' => $isPop,
            'allowed_address_expr' => $addressArg,
            'steps' => $steps,
        ];
    }

    private function buildPopUserCommands(Router $router): string
    {
        $restUser = $this->sanitizeUsername((string) ($router->rest_username ?: 'callysta-api'));
        $sshUser = $this->sanitizeUsername((string) ($router->ssh_username ?: 'callysta-backup'));

        $restIsAdmin = strtolower($restUser) === 'admin';
        $sshIsAdmin = strtolower($sshUser) === 'admin';

        if ($restIsAdmin && $sshIsAdmin) {
            return implode("\n", [
                '/user/group/add name=callysta-ops policy=read,api,rest-api,sensitive,ssh',
                '/user/add name=callysta-ops group=callysta-ops password="ISI_PASSWORD_KUAT_DI_SINI"',
            ]);
        }

        if (! $restIsAdmin && ! $sshIsAdmin && strtolower($restUser) === strtolower($sshUser)) {
            return implode("\n", [
                '/user/group/add name=callysta-ops policy=read,api,rest-api,sensitive,ssh',
                "/user/add name={$restUser} group=callysta-ops password=\"ISI_PASSWORD_KUAT_DI_SINI\"",
            ]);
        }

        $lines = [];
        if (! $restIsAdmin) {
            $lines[] = '/user/group/add name=callysta-rest policy=read,api,rest-api';
            $lines[] = "/user/add name={$restUser} group=callysta-rest password=\"ISI_PASSWORD_REST_DI_SINI\"";
        }
        if (! $sshIsAdmin) {
            $lines[] = '/user/group/add name=callysta-ssh policy=read,sensitive,ssh';
            $lines[] = "/user/add name={$sshUser} group=callysta-ssh password=\"ISI_PASSWORD_SSH_DI_SINI\"";
        }

        return implode("\n", $lines);
    }

    private function formatAddressArg(?string $allowedIp): string
    {
        if ($allowedIp === null || trim($allowedIp) === '') {
            return '""';
        }

        $parts = array_filter(array_map('trim', explode(',', $allowedIp)), static fn (string $p): bool => $p !== '');
        $normalized = [];

        foreach ($parts as $part) {
            if (str_contains($part, '/')) {
                $safe = preg_replace('/[^0-9a-fA-F.:\/]/', '', $part) ?? '';
                if ($safe !== '') {
                    $normalized[] = $safe;
                }

                continue;
            }

            if (filter_var($part, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $normalized[] = "{$part}/32";
            } elseif (filter_var($part, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                $normalized[] = "{$part}/128";
            }
        }

        if ($normalized === []) {
            return '""';
        }

        return implode(',', $normalized);
    }

    private function sanitizeCertCommonName(string $raw): string
    {
        $slug = strtolower(preg_replace('/[^A-Za-z0-9\-]+/', '-', trim($raw)) ?? '');
        $slug = trim($slug, '-');

        return $slug !== '' ? "pop-{$slug}" : 'pop-callysta';
    }

    private function sanitizeUsername(string $raw): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._\-]/', '', trim($raw)) ?? '';

        return $clean !== '' ? $clean : 'callysta-ops';
    }
}
