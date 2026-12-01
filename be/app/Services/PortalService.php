<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client for the InTes portal (SSO and employee master data).
 */
class PortalService
{
    private function baseUrl(): string
    {
        return rtrim((string) config('services.portal.url'), '/');
    }

    private function http(): PendingRequest
    {
        // A portal that cannot be reached should read as that, not as a server error.
        if (!$this->baseUrl()) {
            abort(503, 'Alamat portal InTes (PORTAL_API_URL) belum dikonfigurasi.');
        }

        $http = Http::acceptJson()->timeout(15);

        // The portal runs on an internal certificate on some servers.
        return config('services.portal.verify_ssl') ? $http : $http->withoutVerifying();
    }

    /**
     * Exchange a one-time SSO token for the portal user it belongs to.
     * Returns null when the portal rejects the token.
     */
    public function verifySsoToken(string $token, ?string $appId): ?array
    {
        try {
            $response = $this->http()->post($this->baseUrl() . '/api/sso/verify', [
                'token' => $token,
                'app_id' => $appId ?: config('services.portal.app_id'),
            ]);
        } catch (ConnectionException $e) {
            Log::error('Portal unreachable for SSO verify', ['error' => $e->getMessage()]);
            abort(502, 'Portal InTes tidak bisa dihubungi. Coba lagi beberapa saat.');
        }

        if ($response->failed()) {
            Log::warning('Portal SSO verify failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            return null;
        }

        $data = $response->json('data');

        return is_array($data) ? $data : null;
    }

    /**
     * Active InTes employees, used to pick the owners of a location.
     * Cached for ten minutes: the list changes rarely and the picker calls this often.
     */
    public function employees(): array
    {
        return Cache::remember('portal.employees', 600, function () {
            try {
                $response = $this->http()
                    ->withHeaders(['x-internal' => (string) config('services.portal.internal_token')])
                    ->get($this->baseUrl() . '/api/sso/employees');
            } catch (ConnectionException $e) {
                Log::error('Portal unreachable for employees', ['error' => $e->getMessage()]);
                abort(502, 'Portal InTes tidak bisa dihubungi. Coba lagi beberapa saat.');
            }

            if ($response->failed()) {
                Log::warning('Portal employees request failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                abort(502, 'Gagal mengambil data karyawan dari InTes.');
            }

            $rows = $response->json('data') ?? [];

            return collect($rows)
                ->filter(fn ($row) => !empty($row['employeeId']) && !empty($row['namaLengkap']))
                ->map(fn ($row) => [
                    'employee_id' => (string) $row['employeeId'],
                    'nama' => $row['namaLengkap'],
                    'jabatan' => $row['jabatan'] ?? null,
                    'unit' => $row['unitNama'] ?? null,
                    'email' => $row['email'] ?? null,
                    'nrk' => $row['nrk'] ?? null,
                ])
                ->sortBy('nama')
                ->values()
                ->all();
        });
    }
}
