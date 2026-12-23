<?php
namespace App\Service;

use App\Lookup\VoiceTranscriberInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Speech-to-text through ANY provider that exposes an OpenAI-compatible /audio/transcriptions endpoint
 * (so the provider is a configuration choice, not a code dependency). Disabled unless VOICE_ENDPOINT is set.
 * Audio is sent from memory and never written to disk or the database. A tenant must also be approved
 * (tenant setting voiceProviderApproved) before the controller will use it.
 */
final class ProviderVoiceTranscriber implements VoiceTranscriberInterface
{
    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%env(default::VOICE_ENDPOINT)%')] private readonly ?string $endpoint,
        #[Autowire('%env(default::VOICE_API_KEY)%')] private readonly ?string $apiKey,
        #[Autowire('%env(default::VOICE_MODEL)%')] private readonly ?string $model,
    ) {}

    public function isAvailable(): bool { return !empty($this->endpoint) && str_starts_with((string) $this->endpoint, 'https://'); }

    public function transcribe(string $audioBytes, string $mimeType, string $language): string
    {
        if (!$this->isAvailable()) { throw new \LogicException('No voice provider is configured.'); }
        $ext = str_contains($mimeType, 'mp4') ? 'm4a' : (str_contains($mimeType, 'ogg') ? 'ogg' : 'webm');
        $form = new \Symfony\Component\Mime\Part\Multipart\FormDataPart([
            'model' => $this->model ?: 'whisper-1', 'language' => $language, 'response_format' => 'json',
            'file' => new \Symfony\Component\Mime\Part\DataPart($audioBytes, 'speech.'.$ext, $mimeType),
        ]);
        $res = $this->http->request('POST', $this->endpoint, [
            'headers' => $form->getPreparedHeaders()->toArray() + ($this->apiKey ? ['Authorization' => 'Bearer '.$this->apiKey] : []),
            'body' => $form->bodyToIterable(), 'timeout' => 6, 'max_duration' => 8,
        ]);
        $text = (string) ($res->toArray()['text'] ?? '');
        return mb_substr(trim($text), 0, 200);   // transcript only; the caller shows it to the user before trusting it
    }
}
