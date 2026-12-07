<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SkagamapApiClient
{
    protected function client(): PendingRequest
    {
        $baseUrl = config('cbt.skagamap_base_url');
        $apiKey = config('cbt.api_key');

        if (empty($baseUrl) || empty($apiKey)) {
            throw new RuntimeException('Konfigurasi SKAGAMAP_BASE_URL atau CBT_API_KEY belum lengkap.');
        }

        return Http::baseUrl($baseUrl)
            ->timeout((int) config('cbt.http_timeout', 15))
            ->acceptJson()
            ->withOptions([
                'force_ip_resolve' => 'v4',
                'curl' => defined('CURL_IPRESOLVE_V4') ? [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4] : [],
            ])
            ->withHeaders([
                'X-CBT-API-KEY' => $apiKey,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->get('/api/cbt/ping');
    }

    /**
     * @return array<string, mixed>
     */
    public function masterData(): array
    {
        return $this->get('/api/cbt/master-data');
    }

    /**
     * @return array<string, mixed>
     */
    public function users(?string $role = null, bool $includeStudents = false): array
    {
        $query = array_filter([
            'role' => $role,
            'include_students' => $includeStudents ? 1 : null,
        ], fn (mixed $value): bool => $value !== null);

        return $this->get('/api/cbt/users', $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function students(?int $kelasId = null, int|string|null $examSessionId = 'active', ?string $status = null): array
    {
        $query = array_filter([
            'kelas_id' => $kelasId,
            'exam_session_id' => $examSessionId,
            'status' => $status,
        ], fn (mixed $value): bool => $value !== null);

        return $this->get('/api/cbt/students', $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function schedules(
        int|string|null $examSessionId = 'active',
        ?string $examDate = null,
        ?int $classId = null,
        ?int $mapelId = null,
    ): array {
        $query = array_filter([
            'exam_session_id' => $examSessionId,
            'exam_date' => $examDate,
            'class_id' => $classId,
            'mapel_id' => $mapelId,
        ], fn (mixed $value): bool => $value !== null);

        return $this->get('/api/cbt/schedules', $query);
    }

    /**
     * @return array{ok: bool, status: int, user: array<string, mixed>|null, student: array<string, mixed>|null, message: string|null}
     */
    public function verifyCredentials(string $login, string $password): array
    {
        try {
            $response = $this->client()->post('/api/cbt/verify-credentials', [
                'login' => $login,
                'password' => $password,
            ]);
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'status' => 503,
                'user' => null,
                'student' => null,
                'message' => 'Tidak dapat terhubung ke server SkagaMap: '.$exception->getMessage(),
            ];
        }

        $json = $response->json();
        if (! is_array($json)) {
            return [
                'ok' => false,
                'status' => $response->status(),
                'user' => null,
                'student' => null,
                'message' => 'Respons tidak valid dari server SkagaMap.',
            ];
        }

        return [
            'ok' => (bool) ($json['ok'] ?? false) && $response->successful(),
            'status' => $response->status(),
            'user' => is_array($json['user'] ?? null) ? $json['user'] : null,
            'student' => is_array($json['student'] ?? null) ? $json['student'] : null,
            'message' => isset($json['message']) ? (string) $json['message'] : null,
        ];
    }

    /**
     * @param  array<int, int>  $linkedScheduleIds
     * @param  array<int, int>  $unlinkedScheduleIds
     * @return array{ok: bool, updated_count: int, cleared_count: int, message: string|null}
     */
    public function syncScheduleLinks(
        string $packageCode,
        ?string $packageTitle,
        array $linkedScheduleIds,
        array $unlinkedScheduleIds = [],
    ): array {
        if ($linkedScheduleIds === [] && $unlinkedScheduleIds === []) {
            return ['ok' => true, 'updated_count' => 0, 'cleared_count' => 0, 'message' => null];
        }

        try {
            $response = $this->client()->post('/api/cbt/sync-schedule-links', [
                'package_code' => $packageCode,
                'package_title' => $packageTitle,
                'linked_schedule_ids' => array_values($linkedScheduleIds),
                'unlinked_schedule_ids' => array_values($unlinkedScheduleIds),
            ]);
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'updated_count' => 0,
                'cleared_count' => 0,
                'message' => 'Tidak dapat mengirim pembaruan link ke SkagaMap: '.$exception->getMessage(),
            ];
        }

        $json = $response->json();
        if (! $response->successful() || ! is_array($json) || ! ($json['ok'] ?? false)) {
            return [
                'ok' => false,
                'updated_count' => 0,
                'cleared_count' => 0,
                'message' => is_array($json) && isset($json['message'])
                    ? (string) $json['message']
                    : "SkagaMap mengembalikan HTTP {$response->status()}.",
            ];
        }

        return [
            'ok' => true,
            'updated_count' => (int) ($json['updated_count'] ?? 0),
            'cleared_count' => (int) ($json['cleared_count'] ?? 0),
            'message' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    protected function get(string $uri, array $query = []): array
    {
        try {
            $response = $this->client()->get($uri, $query);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Koneksi ke SkagaMap gagal: '.$exception->getMessage(), 0, $exception);
        }

        if (! $response->successful()) {
            $message = $response->json('message') ?? $response->body();

            throw new RuntimeException("SkagaMap API ({$uri}) mengembalikan HTTP {$response->status()}: {$message}");
        }

        $payload = $response->json();
        if (! is_array($payload) || ! ($payload['ok'] ?? false)) {
            throw new RuntimeException("Respons SkagaMap API ({$uri}) tidak valid.");
        }

        return $payload;
    }
}
