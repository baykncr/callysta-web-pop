<?php

namespace App\Services\Mikrotik;

use App\Models\Router;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MikrotikRestClient
{
    /**
     * Test connectivity to RouterOS v7 REST API and return router identity & resource info.
     *
     * @return array{identity: string, version: ?string, board_name: ?string, uptime: ?string}
     */
    public function testConnection(Router $router): array
    {
        $identityData = $this->getJson($router, '/system/identity');
        $resourceData = null;

        try {
            $resourceData = $this->getJson($router, '/system/resource');
        } catch (RuntimeException) {
            // /system/resource is optional if policy restricts it; /system/identity is sufficient.
        }

        return [
            'identity' => (string) ($identityData['name'] ?? $router->name),
            'version' => is_array($resourceData) ? ($resourceData['version'] ?? null) : null,
            'board_name' => is_array($resourceData) ? ($resourceData['board-name'] ?? null) : null,
            'uptime' => is_array($resourceData) ? ($resourceData['uptime'] ?? null) : null,
        ];
    }

    /**
     * Fetch all PPP secrets from /rest/ppp/secret.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchPppSecrets(Router $router): array
    {
        $data = $this->getJson($router, '/ppp/secret');

        if (! array_is_list($data)) {
            return [];
        }

        return array_values(array_filter($data, static fn (mixed $item): bool => is_array($item)));
    }

    /**
     * Fetch all active PPP sessions from /rest/ppp/active.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchPppActive(Router $router): array
    {
        $data = $this->getJson($router, '/ppp/active');

        if (! array_is_list($data)) {
            return [];
        }

        return array_values(array_filter($data, static fn (mixed $item): bool => is_array($item)));
    }

    /**
     * Execute a GET request against the router's REST API and return decoded JSON.
     *
     * @return array<mixed>
     */
    private function getJson(Router $router, string $endpoint): array
    {
        $url = rtrim($router->restBaseUrl(), '/').'/'.ltrim($endpoint, '/');

        try {
            $response = $this->client($router)->get($url);
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                "Tidak dapat terhubung ke {$router->name} ({$router->host}:{$router->rest_port}): {$exception->getMessage()}",
                previous: $exception,
            );
        }

        $this->ensureSuccess($router, $endpoint, $response);

        $decoded = $response->json();

        if (! is_array($decoded)) {
            throw new RuntimeException(
                "Respons REST API dari {$router->name} ({$endpoint}) bukan JSON yang valid."
            );
        }

        return $decoded;
    }

    /**
     * Build the configured HTTP client for a MikroTik RouterOS v7 node.
     */
    private function client(Router $router): PendingRequest
    {
        $request = Http::withBasicAuth((string) $router->rest_username, (string) $router->rest_password)
            ->acceptJson()
            ->connectTimeout(8)
            ->timeout(25);

        if (! $router->rest_verify_ssl) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    /**
     * Raise a clear Indonesian error message when MikroTik REST API responds with an error.
     */
    private function ensureSuccess(Router $router, string $endpoint, Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $detail = $response->json('detail') ?? $response->json('message') ?? $response->body();
        $detailText = is_string($detail) ? trim($detail) : '';

        if ($status === 401) {
            throw new RuntimeException(
                "Autentikasi REST API gagal untuk {$router->name} (HTTP 401). Periksa username/password REST API."
            );
        }

        if ($status === 403) {
            throw new RuntimeException(
                "Akses REST API ditolak untuk {$router->name} pada {$endpoint} (HTTP 403). Pastikan user memiliki policy read,api,rest-api."
            );
        }

        throw new RuntimeException(
            "Error REST API {$router->name} pada {$endpoint} (HTTP {$status})".($detailText !== '' ? ": {$detailText}" : '.')
        );
    }
}
