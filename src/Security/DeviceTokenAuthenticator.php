<?php
namespace App\Security;

use App\Entity\User;
use App\Service\AuthService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

final class DeviceTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(private readonly AuthService $auth, private readonly EntityManagerInterface $em) {}

    public function supports(Request $request): ?bool
    {
        return !str_starts_with($request->getPathInfo(), '/api/auth/otp');
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (!str_starts_with($header, 'Bearer ')) {
            throw new CustomUserMessageAuthenticationException('Missing token');
        }
        $device = $this->auth->findDevice(substr($header, 7));
        if ($device === null) {
            throw new CustomUserMessageAuthenticationException('Invalid or revoked device');
        }
        $device->touch();
        $request->attributes->set('_device', $device);
        $this->em->flush();

        return new SelfValidatingPassport(new UserBadge((string) $device->getUserId(), function (string $id) use ($device): User {
            $user = $this->em->getRepository(User::class)->findOneBy(['id' => (int) $id, 'tenantId' => $device->getTenantId()]);
            if (!$user instanceof User || !$user->isActive()) {
                throw new CustomUserMessageAuthenticationException('Account disabled');
            }
            return $user;
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => 'unauthorized'], 401);
    }
}
