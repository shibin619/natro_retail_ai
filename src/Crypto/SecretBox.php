<?php
namespace App\Crypto;

/** Encrypts source credentials at rest (libsodium secretbox). */
final class SecretBox
{
    public function __construct(private readonly KeyProviderInterface $keys) {}

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->keys->getKey()));
    }

    public function decrypt(string $blob): string
    {
        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new \RuntimeException('Invalid secret blob.');
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->keys->getKey());
        if ($plain === false) {
            throw new \RuntimeException('Secret could not be decrypted.');
        }
        return $plain;
    }
}
