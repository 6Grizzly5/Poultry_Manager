<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
use RuntimeException;
class CryptoService
{
    private function client()
    {
        $url = rtrim((string) config('services.crypto.url'), '/');
        $token = (string) config('services.crypto.token');
        if ($token === '') throw new RuntimeException('CRYPTO_SERVICE_TOKEN non configuré.');
        return Http::baseUrl($url)->acceptJson()->asJson()->withHeader('X-Service-Token',$token)->timeout((int) config('services.crypto.timeout', 8));
    }
    public function encrypt(string $text): string
    {
        $response = $this->client()->post('/v1/encrypt/',['text'=>$text])->throw()->json();
        return $response['ciphertext'];
    }
    public function decrypt(string $ciphertext): string
    {
        $response = $this->client()->post('/v1/decrypt/',['ciphertext'=>$ciphertext])->throw()->json();
        return $response['text'];
    }
}
