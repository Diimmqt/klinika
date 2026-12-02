<?php

namespace App\Services\Satusehat;

use App\Models\Clinic;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SatusehatClient
{
    public function __construct(
        public readonly Clinic $clinic,
    ) {}

    /**
     * Buat instance client SATUSEHAT khusus untuk klinik tertentu (default: klinik aktif saat ini).
     */
    public static function forClinic(Clinic|string|null $clinic = null): self
    {
        if ($clinic instanceof Clinic) {
            return new self($clinic);
        }

        $code = is_string($clinic) && $clinic !== '' ? $clinic : User::activeClinicCode();
        $resolved = Clinic::findByCode($code);

        if (! $resolved) {
            throw new SatusehatException("Data klinik '{$code}' tidak ditemukan di master klinik.");
        }

        return new self($resolved);
    }

    public function isEnabled(): bool
    {
        return $this->clinic->isSatusehatEnabled();
    }

    public function mode(): string
    {
        return $this->clinic->satusehat_mode ?: Clinic::MODE_DISABLED;
    }

    public function organizationId(): ?string
    {
        return $this->clinic->satusehat_organization_id;
    }

    /**
     * Kunci cache token dipisah per kode klinik, mode lingkungan, dan sidik jari client_id.
     */
    public function tokenCacheKey(): string
    {
        $fingerprint = substr(hash('sha256', (string) $this->clinic->satusehat_client_id), 0, 12);

        return "satusehat:token:{$this->clinic->code}:{$this->mode()}:{$fingerprint}";
    }

    public function forgetToken(): void
    {
        Cache::forget($this->tokenCacheKey());
    }

    /**
     * Ambil OAuth2 Access Token milik klinik ini (otomatis di-cache sampai mendekati masa kedaluwarsa).
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        if (! $this->isEnabled()) {
            throw new SatusehatException(
                "Integrasi SATUSEHAT untuk klinik {$this->clinic->code} belum diaktifkan atau kredensial belum lengkap."
            );
        }

        $cacheKey = $this->tokenCacheKey();
        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $authUrl = rtrim($this->endpointConfig('auth_url'), '/');
        $timeout = (int) config('services.satusehat.timeout', 15);
        $bufferSeconds = (int) config('services.satusehat.token_cache_buffer_seconds', 120);

        $response = Http::asForm()
            ->timeout($timeout)
            ->acceptJson()
            ->post("{$authUrl}/accesstoken?grant_type=client_credentials", [
                'client_id' => (string) $this->clinic->satusehat_client_id,
                'client_secret' => (string) $this->clinic->satusehat_client_secret,
            ]);

        $payload = $response->json();

        if ($response->failed() || empty($payload['access_token'])) {
            $detail = $this->extractErrorMessage($response, 'Gagal mendapatkan Access Token SATUSEHAT.');

            Log::warning('SATUSEHAT token request failed', [
                'klinik_id' => $this->clinic->code,
                'mode' => $this->mode(),
                'status' => $response->status(),
                'detail' => $detail,
            ]);

            throw new SatusehatException($detail, $response->status(), is_array($payload) ? $payload : null);
        }

        $token = (string) $payload['access_token'];
        $expiresIn = max(60, ((int) ($payload['expires_in'] ?? 1799)) - $bufferSeconds);

        Cache::put($cacheKey, $token, now()->addSeconds($expiresIn));

        return $token;
    }

    /**
     * Uji koneksi kredensial SATUSEHAT klinik (digunakan oleh tombol "Tes Koneksi" di Tahap 3).
     *
     * @return array{connected: bool, mode: string, organization_id: ?string, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->isEnabled()) {
            return [
                'connected' => false,
                'mode' => $this->mode(),
                'organization_id' => $this->organizationId(),
                'message' => 'Mode SATUSEHAT masih nonaktif atau Organization ID / Client ID / Client Secret belum lengkap.',
            ];
        }

        $tokenFetched = false;

        try {
            $this->getAccessToken(forceRefresh: true);
            $tokenFetched = true;

            $orgId = (string) $this->organizationId();
            $org = $this->get('Organization/'.rawurlencode($orgId));
            $orgName = is_string($org['name'] ?? null) && trim($org['name']) !== ''
                ? trim($org['name'])
                : $this->clinic->name;

            $this->clinic->update(['satusehat_connected_at' => now()]);

            return [
                'connected' => true,
                'mode' => $this->mode(),
                'organization_id' => $orgId,
                'message' => "Terhubung ke SATUSEHAT ({$this->mode()}): {$orgName} (Org ID: {$orgId}).",
            ];
        } catch (SatusehatException $e) {
            $this->clinic->update(['satusehat_connected_at' => null]);

            $prefix = $tokenFetched
                ? "Token OAuth2 valid, namun Organization ID '{$this->organizationId()}' ditolak server SATUSEHAT: "
                : '';

            return [
                'connected' => false,
                'mode' => $this->mode(),
                'organization_id' => $this->organizationId(),
                'message' => $prefix.$e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, ['query' => $query]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function post(string $path, array $payload): array
    {
        return $this->request('POST', $path, ['json' => $payload]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function put(string $path, array $payload): array
    {
        return $this->request('PUT', $path, ['json' => $payload]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $operations
     * @return array<string, mixed>
     */
    public function patch(string $path, array $operations): array
    {
        return $this->request('PATCH', $path, [
            'headers' => ['Content-Type' => 'application/json-patch+json'],
            'body' => json_encode($operations, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * Kirim request FHIR standar dengan auto-refresh token 1x jika terkena 401 Unauthorized.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $options = [], bool $retriedAfter401 = false): array
    {
        $token = $this->getAccessToken();
        $baseUrl = rtrim($this->endpointConfig('fhir_url'), '/');
        $url = $baseUrl.'/'.ltrim($path, '/');
        $timeout = (int) config('services.satusehat.timeout', 15);

        $headers = array_merge([
            'Accept' => 'application/fhir+json',
        ], $options['headers'] ?? []);

        $pending = Http::withToken($token)
            ->withHeaders($headers)
            ->timeout($timeout);

        if (isset($options['json'])) {
            $pending = $pending->withBody(
                json_encode($options['json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'application/fhir+json'
            );
            unset($options['json']);
        }

        unset($options['headers']);

        $response = $pending->send($method, $url, $options);

        if ($response->status() === 401 && ! $retriedAfter401) {
            $this->getAccessToken(forceRefresh: true);

            return $this->request($method, $path, $options, true);
        }

        $decoded = $response->json();

        if ($response->failed()) {
            $detail = $this->extractErrorMessage($response, "Permintaan {$method} {$path} ke SATUSEHAT gagal.");

            Log::warning('SATUSEHAT FHIR request failed', [
                'klinik_id' => $this->clinic->code,
                'mode' => $this->mode(),
                'method' => $method,
                'path' => $path,
                'status' => $response->status(),
                'detail' => $detail,
            ]);

            throw new SatusehatException($detail, $response->status(), is_array($decoded) ? $decoded : null);
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function endpointConfig(string $key): string
    {
        $env = $this->mode() === Clinic::MODE_PRODUCTION ? 'production' : 'sandbox';
        $value = config("services.satusehat.environments.{$env}.{$key}");

        if (! is_string($value) || $value === '') {
            throw new SatusehatException("Konfigurasi URL SATUSEHAT ({$env}.{$key}) belum diatur di config/services.php.");
        }

        return $value;
    }

    private function extractErrorMessage(Response $response, string $fallback): string
    {
        $json = $response->json();

        if (is_array($json)) {
            if (! empty($json['issue'][0]['details']['text'])) {
                $msg = (string) $json['issue'][0]['details']['text'];
                if (! empty($json['issue'][0]['diagnostics'])) {
                    $msg .= ' — '.$json['issue'][0]['diagnostics'];
                }

                return $msg;
            }

            if (! empty($json['issue'][0]['diagnostics'])) {
                return (string) $json['issue'][0]['diagnostics'];
            }

            if (! empty($json['fault']['faultstring'])) {
                return (string) $json['fault']['faultstring'];
            }

            if (! empty($json['error_description'])) {
                return (string) $json['error_description'];
            }
        }

        return "{$fallback} (HTTP {$response->status()})";
    }
}
