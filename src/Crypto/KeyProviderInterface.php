<?php
namespace App\Crypto;

interface KeyProviderInterface
{
    /** 32-byte raw key. Swap this implementation for a KMS/escrowed provider later. */
    public function getKey(): string;
}
