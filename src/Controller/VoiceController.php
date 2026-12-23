<?php
namespace App\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Lookup\VoiceTranscriberInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class VoiceController
{
    private const MAX_BYTES = 1_500_000;

    public function __construct(
        private readonly VoiceTranscriberInterface $voice,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'limiter.voice')] private readonly RateLimiterFactory $limiter,
    ) {}

    /** multipart: audio (<=1.5MB), language en|ta|ml. Audio is processed in memory and never stored. */
    #[Route('/api/voice/transcribe', methods: ['POST'])]
    public function transcribe(Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $tenant = $this->em->find(Tenant::class, $user->getTenantId());
        if (!$this->voice->isAvailable() || !($tenant?->getSettings()['voiceProviderApproved'] ?? false)) {
            return new JsonResponse(['error' => 'voice_not_enabled', 'message' => 'Voice is not enabled for this shop. Type or scan instead.'], 501);
        }
        if (!$this->limiter->create((string) $user->getId())->consume()->isAccepted()) { return new JsonResponse(['error' => 'too_many_requests'], 429); }
        $file = $r->files->get('audio');
        $lang = in_array($r->request->get('language'), ['en', 'ta', 'ml'], true) ? $r->request->get('language') : 'en';
        if (!$file || !$file->isValid() || $file->getSize() > self::MAX_BYTES || !str_starts_with((string) $file->getMimeType(), 'audio/') && !str_starts_with((string) $file->getMimeType(), 'video/webm')) {
            return new JsonResponse(['error' => 'audio_required'], 422);
        }
        try {
            $text = $this->voice->transcribe((string) file_get_contents($file->getPathname()), (string) $file->getMimeType(), $lang);
        } catch (\Throwable) {
            return new JsonResponse(['error' => 'transcription_failed', 'message' => 'Could not hear that. Type instead.'], 502);
        }
        @unlink($file->getPathname());   // temp upload removed immediately
        return new JsonResponse(['text' => $text]);
    }
}
