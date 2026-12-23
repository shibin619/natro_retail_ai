<?php
namespace App\Lookup;

/** Provider-independent speech-to-text gateway. Audio must not be retained by implementations. */
interface VoiceTranscriberInterface
{
    public function isAvailable(): bool;

    /** @param string $language en|ta|ml */
    public function transcribe(string $audioBytes, string $mimeType, string $language): string;
}
