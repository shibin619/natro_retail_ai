<?php
namespace App\Controller;

use App\Entity\ProductImage;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Optional product photo. Private storage; served only to signed-in users of the same tenant. */
final class ProductImageController
{
    private const ALLOWED = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const MAX_BYTES = 2_000_000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%/var/images')] private readonly string $dir,
    ) {}

    #[Route('/api/products/{barcode}/image', requirements: ['barcode' => '[A-Za-z0-9\-.]{1,64}'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function upload(string $barcode, Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $file = $r->files->get('image');
        if (!$file || !$file->isValid() || $file->getSize() > self::MAX_BYTES) { return new JsonResponse(['error' => 'image_required_max_2mb'], 422); }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        if (!isset(self::ALLOWED[$mime]) || @getimagesize($file->getPathname()) === false) { return new JsonResponse(['error' => 'only_jpeg_png_webp'], 422); }

        $tenantId = $user->getTenantId();
        $name = bin2hex(random_bytes(16)).'.'.self::ALLOWED[$mime];   // never the client's file name
        $file->move($this->dir.'/'.$tenantId, $name);
        $rel = $tenantId.'/'.$name;

        $img = $this->em->getRepository(ProductImage::class)->findOneBy(['tenantId' => $tenantId, 'barcode' => $barcode]);
        if ($img) { @unlink($this->dir.'/'.$img->getPath()); $img->replace($rel, $mime); }
        else { $this->em->persist(new ProductImage($tenantId, $barcode, $rel, $mime)); }
        $this->em->flush();
        return new JsonResponse(['status' => 'saved'], 201);
    }

    #[Route('/api/products/{barcode}/image', requirements: ['barcode' => '[A-Za-z0-9\-.]{1,64}'], methods: ['GET'])]
    public function show(string $barcode, #[CurrentUser] User $user): Response
    {
        $img = $this->em->getRepository(ProductImage::class)->findOneBy(['tenantId' => $user->getTenantId(), 'barcode' => $barcode]);
        $path = $img ? $this->dir.'/'.$img->getPath() : null;
        if (!$img || !is_file($path)) { return new Response('', 204); }   // no photo is normal, not an error
        $resp = new BinaryFileResponse($path);
        $resp->headers->set('Content-Type', $img->getMime());
        $resp->headers->set('X-Content-Type-Options', 'nosniff');
        $resp->headers->set('Cache-Control', 'private, max-age=3600');
        $resp->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'product');
        return $resp;
    }
}
