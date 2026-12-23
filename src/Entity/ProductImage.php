<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'product_image')]
#[ORM\UniqueConstraint(name: 'uniq_image_tenant_barcode', columns: ['tenant_id', 'barcode'])]
class ProductImage
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column(length: 64)]
    private string $barcode;
    /** Relative to var/images. Private storage; served only through an authenticated, tenant-scoped route. */
    #[ORM\Column(length: 255)]
    private string $path;
    #[ORM\Column(length: 24)]
    private string $mime;

    public function __construct(int $tenantId, string $barcode, string $path, string $mime)
    { $this->tenantId = $tenantId; $this->barcode = $barcode; $this->path = $path; $this->mime = $mime; }
    public function replace(string $path, string $mime): void { $this->path = $path; $this->mime = $mime; }
    public function getPath(): string { return $this->path; }
    public function getMime(): string { return $this->mime; }
}
