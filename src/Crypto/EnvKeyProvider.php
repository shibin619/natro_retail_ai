<?php
namespace App\Crypto;

final class EnvKeyProvider implements KeyProviderInterface
{
    public function __construct(private readonly string $masterKeyB64) {}

    public function getKey(): string
    {
        $key = base64_decode($this->masterKeyB64, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new \RuntimeException('NATRO_MASTER_KEY must be a base64-encoded 32-byte key.');
        }
        return $key;
    }
}
