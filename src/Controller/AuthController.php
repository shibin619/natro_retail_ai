<?php
namespace App\Controller;

use App\Entity\Device;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\AuthService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api')]
final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly EntityManagerInterface $em,
        private readonly \App\Lookup\VoiceTranscriberInterface $voice,
        #[Autowire(service: 'limiter.otp_request')] private readonly RateLimiterFactory $otpRequestLimiter,
        #[Autowire(service: 'limiter.otp_verify')] private readonly RateLimiterFactory $otpVerifyLimiter,
    ) {}

    #[Route('/auth/otp/request', methods: ['POST'])]
    public function request(Request $r): JsonResponse
    {
        $email = mb_strtolower(trim((string) ($r->toArray()['email'] ?? '')));
        $limit = $this->otpRequestLimiter->create($email.'|'.$r->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'too_many_requests'], 429, ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->auth->requestOtp($email);
        }
        return new JsonResponse(['status' => 'sent_if_account_exists'], 202);   // identical either way
    }

    #[Route('/auth/otp/verify', methods: ['POST'])]
    public function verify(Request $r): JsonResponse
    {
        $b = $r->toArray();
        $email = mb_strtolower(trim((string) ($b['email'] ?? '')));
        if (!$this->otpVerifyLimiter->create($email.'|'.$r->getClientIp())->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'too_many_requests'], 429);
        }
        try {
            $res = $this->auth->verifyOtp($email, (string) ($b['code'] ?? ''), (string) ($b['deviceLabel'] ?? 'Device'));
        } catch (\DomainException) {
            return new JsonResponse(['error' => 'device_limit', 'message' => 'This account already has 3 devices. Ask the owner to remove one.'], 403);
        }
        if ($res === null) {
            return new JsonResponse(['error' => 'invalid_code'], 401);
        }
        return new JsonResponse(['token' => $res['token']] + $this->profile($res['user']));
    }

    #[Route('/me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse($this->profile($user));
    }

    #[Route('/auth/logout', methods: ['POST'])]
    public function logout(Request $r): JsonResponse
    {
        $device = $r->attributes->get('_device');
        if ($device instanceof Device) { $device->revoke(); $this->em->flush(); }
        return new JsonResponse(['status' => 'logged_out']);
    }

    private function profile(User $u): array
    {
        $t = $this->em->find(Tenant::class, $u->getTenantId());
        $s = $t?->getSettings() ?? [];
        return ['email' => $u->getEmail(), 'role' => $u->getRole(), 'tenant' => $t?->getName(),
            'settings' => ['browserSpeech' => (bool) ($s['browserSpeech'] ?? false), 'serverVoice' => $this->voice->isAvailable() && (bool) ($s['voiceProviderApproved'] ?? false),
                'offlineLeaseHours' => (int) ($s['offlineLeaseHours'] ?? 72)]];
    }
}
