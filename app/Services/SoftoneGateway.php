<?php

namespace App\Services;

use App\Models\SoftoneConnection;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SoftoneGateway
{
    public static function demo(int $company): bool
    {
        return app()->environment(['local', 'testing']) && $company > 0
            && $company === (int) config('softone.demo_company_id');
    }

    public static function unlimitedPreviewUploads(?User $user, int $company): bool
    {
        return self::demo($company) && $user !== null
            && (int) $user->company_id === $company
            && (int) $user->id > 0
            && (int) $user->id === (int) config('softone.unlimited_preview_upload_user_id');
    }

    public static function endpoint(): ?string
    {
        $url = config('softone.endpoint');

        // Deployment-defined exact target; never accept URLs from users, invoices or QR codes.
        return is_string($url) && preg_match('~\Ahttps://[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.oncloud\.gr/s1services\z~i', $url)
            ? $url : null;
    }

    public function login(SoftoneConnection $connection, string $endpoint): string
    {
        $options = $connection->options;
        $credentials = $connection->credentials;
        $response = $this->request($endpoint, [
            'service' => 'login',
            'username' => $credentials['username'],
            'password' => $credentials['password'],
            'appId' => (string) $options['app_id'],
            'COMPANY' => (string) $options['erp_company'],
            'BRANCH' => (string) $options['branch'],
            'MODULE' => (string) $options['module'],
            'REFID' => (string) $options['ref_id'],
        ]);

        if ($response['success'] !== true || ! is_string($response['clientID'] ?? null) || $response['clientID'] === '') {
            throw new RuntimeException('softone_login');
        }

        return $response['clientID'];
    }

    public function request(string $endpoint, array $data): array
    {
        // No retries (a timeout can follow a committed ERP write), redirects, or raw ERP errors.
        $response = Http::asJson()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(10)
            ->post($endpoint, $data);
        $json = $response->json();
        if (! $response->successful() || ! is_array($json) || ! is_bool($json['success'] ?? null)) {
            throw new RuntimeException('softone_response');
        }

        return $json;
    }
}
