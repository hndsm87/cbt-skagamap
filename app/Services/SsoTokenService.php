<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class SsoTokenService
{
    /**
     * Verifikasi token SSO berformat base64url(payload).base64url(hmac_sha256),
     * validasi masa berlaku, dan tandai nonce jti sebagai sudah dipakai.
     *
     * @return array<string, mixed>
     */
    public function verifyAndConsume(string $token): array
    {
        $secret = (string) config('cbt.sso_secret');
        if ($secret === '') {
            throw new InvalidArgumentException('CBT_SSO_SECRET belum dikonfigurasi.');
        }

        $parts = explode('.', trim($token));
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new InvalidArgumentException('Format token SSO tidak valid.');
        }

        [$encodedPayload, $encodedSignature] = $parts;

        $expectedRawSignature = hash_hmac('sha256', $encodedPayload, $secret, true);
        $expectedEncodedSignature = $this->base64UrlEncode($expectedRawSignature);

        if (! hash_equals($expectedEncodedSignature, $encodedSignature)) {
            throw new InvalidArgumentException('Tanda tangan token SSO tidak valid.');
        }

        $decodedPayload = $this->base64UrlDecode($encodedPayload);
        if ($decodedPayload === null) {
            throw new InvalidArgumentException('Payload token SSO gagal didekode.');
        }

        $payload = json_decode($decodedPayload, true);
        if (! is_array($payload)) {
            throw new InvalidArgumentException('Payload JSON token SSO tidak valid.');
        }

        $exp = isset($payload['exp']) ? (int) $payload['exp'] : 0;
        if ($exp < time()) {
            throw new InvalidArgumentException('Token SSO sudah kedaluwarsa. Silakan ulangi dari SkagaMap.');
        }

        $jti = isset($payload['jti']) ? trim((string) $payload['jti']) : '';
        if ($jti === '') {
            throw new InvalidArgumentException('Nonce token (jti) tidak ditemukan.');
        }

        $context = isset($payload['context']) ? (string) $payload['context'] : '';
        if (! in_array($context, ['student', 'student_portal', 'staff'], true)) {
            throw new InvalidArgumentException('Konteks token SSO tidak dikenali.');
        }

        $ttlSeconds = max(1, $exp - time());
        $cacheKey = 'cbt:sso:jti:'.$jti;

        if (! Cache::add($cacheKey, true, $ttlSeconds)) {
            throw new InvalidArgumentException('Token SSO sudah pernah digunakan (replay terdeteksi).');
        }

        return $payload;
    }

    protected function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    protected function base64UrlDecode(string $encoded): ?string
    {
        $remainder = strlen($encoded) % 4;
        if ($remainder > 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
