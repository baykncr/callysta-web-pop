<?php

namespace App\Services\Backup;

use App\Models\Router;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Throwable;

class MikrotikSshClient
{
    /**
     * Stream `/export show-sensitive` (or automatic `/export` fallback on RouterOS v6)
     * directly from MikroTik over SSH without writing to flash.
     */
    public function exportSensitive(Router $router): string
    {
        $ssh = $this->connect($router);

        try {
            $command = (string) config('backup_pop.export_command', '/export show-sensitive');
            $normalized = $this->runExportCommand($ssh, $command, $router);

            // Auto-fallback for RouterOS v6 where `show-sensitive` flag does not exist (`/export` already includes sensitive data).
            $lower = strtolower($normalized);
            if (
                str_contains($command, 'show-sensitive')
                && (str_contains($lower, 'expected end of command') || str_contains($lower, 'syntax error'))
            ) {
                $command = '/export';
                $normalized = $this->runExportCommand($ssh, $command, $router);
                $lower = strtolower($normalized);
            }

            if (
                str_contains($lower, 'not enough permissions')
                || str_contains($lower, 'bad command name')
                || str_contains($lower, 'syntax error')
                || str_contains($lower, 'expected end of command')
            ) {
                throw new RuntimeException(
                    "RouterOS menolak perintah {$command} pada {$router->area_code}: ".substr($normalized, 0, 200)
                );
            }

            return $normalized."\n";
        } finally {
            $ssh->disconnect();
        }
    }

    /**
     * Test SSH connectivity and return RouterOS identity output (works on RouterOS v6 & v7).
     */
    public function testConnection(Router $router): string
    {
        $ssh = $this->connect($router);

        try {
            $output = (string) $ssh->exec('/system identity print');
            $cleaned = trim(str_replace(["\r", "\0"], '', $output));

            if (preg_match('/name:\s*(.+)/i', $cleaned, $matches) === 1) {
                return trim($matches[1]);
            }

            return $cleaned !== '' ? $cleaned : $router->name;
        } finally {
            $ssh->disconnect();
        }
    }

    private function runExportCommand(SSH2 $ssh, string $command, Router $router): string
    {
        $output = $ssh->exec($command);

        if (! is_string($output)) {
            throw new RuntimeException("Gagal membaca stream output SSH dari {$router->area_code}.");
        }

        $normalized = str_replace("\r\n", "\n", $output);
        $normalized = str_replace("\r", "\n", $normalized);
        $normalized = trim(str_replace("\0", '', $normalized));

        if ($normalized === '') {
            throw new RuntimeException(
                "Output {$command} dari {$router->area_code} kosong. Pastikan user SSH memiliki policy read,sensitive,ssh."
            );
        }

        return $normalized;
    }

    /**
     * Open an authenticated SSH2 session to the router.
     */
    private function connect(Router $router): SSH2
    {
        if (! $router->hasSshCredentials()) {
            throw new RuntimeException(
                "Kredensial SSH untuk {$router->area_code} ({$router->name}) belum diisi di Master Router."
            );
        }

        $timeout = max(10, (int) config('backup_pop.ssh_timeout', 60));

        try {
            $ssh = new SSH2(trim($router->host), $router->ssh_port, $timeout);
            $ssh->setTimeout($timeout);

            if (! $ssh->login((string) $router->ssh_username, (string) $router->ssh_password)) {
                throw new RuntimeException(
                    "Login SSH gagal ke {$router->area_code} ({$router->host}:{$router->ssh_port}). Periksa username/password SSH."
                );
            }

            return $ssh;
        } catch (RuntimeException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $hint = '';
            $raw = $exception->getMessage();
            if (str_contains($raw, '10061') || stripos($raw, 'refused') !== false) {
                $hint = ' (Port SSH mati / port berbeda / IP publik belum masuk Available From).';
            } elseif (str_contains($raw, '10060') || stripos($raw, 'timed out') !== false) {
                $hint = ' (Timeout — cek IP, Firewall input, atau port-forward NAT).';
            }

            throw new RuntimeException(
                "Tidak dapat terhubung ke SSH {$router->area_code} ({$router->host}:{$router->ssh_port}): {$raw}{$hint}",
                previous: $exception,
            );
        }
    }
}
