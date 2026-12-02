<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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

    /**
     * How many active employees InTes has, for the dashboards. Null when the
     * portal cannot be asked: a dashboard must still load, and must not wait
     * on the portal again for the next minute.
     */
    public function employeeCount(): ?int
    {
        if (Cache::has('portal.employees.down')) {
            return null;
        }

        try {
            return count($this->employees());
        } catch (HttpExceptionInterface $e) {
            Cache::put('portal.employees.down', true, 60);

            return null;
        }
    }

    /**
     * Active organisation units of InTes (bagian, sub bagian, seksi, ...), for
     * the department dropdown. Cached for ten minutes.
     */
    public function organizationUnits(): array
    {
        return Cache::remember('portal.units', 600, function () {
            try {
                $response = $this->http()
                    ->withHeaders(['x-internal' => (string) config('services.portal.internal_token')])
                    ->get($this->baseUrl() . '/api/sso/organization-units');
            } catch (ConnectionException $e) {
                Log::error('Portal unreachable for organization units', ['error' => $e->getMessage()]);
                abort(502, 'Portal InTes tidak bisa dihubungi. Coba lagi beberapa saat.');
            }

            if ($response->failed()) {
                Log::warning('Portal organization units request failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                abort(502, 'Gagal mengambil data unit organisasi dari InTes.');
            }

            return collect($response->json('data') ?? [])
                ->filter(fn ($row) => !empty($row['nama']) && ($row['isActive'] ?? true))
                ->map(fn ($row) => [
                    'id' => (string) ($row['id'] ?? ''),
                    'kode' => $row['kode'] ?? null,
                    'nama' => $row['nama'],
                    'tipe' => $row['tipe'] ?? null,
                    'parent_id' => $row['parentId'] ?? null,
                ])
                ->sortBy('nama')
                ->values()
                ->all();
        });
    }
}
