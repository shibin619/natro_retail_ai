<?php
namespace App\Connector;

use App\Crypto\SecretBox;
use App\Entity\SourceConfig;
use App\Lookup\ConnectorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ConnectorFactory
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HttpClientInterface $http,
        private readonly SecretBox $secrets,
        private readonly \App\Lookup\SnapshotStoreInterface $snapshots,
        #[Autowire('%kernel.project_dir%/var/demo_source_down')] private readonly string $outageFlag,
    ) {}

    /** Returns null when the tenant has no enabled source (lookup then uses saved data only). */
    public function forTenant(int $tenantId): ?ConnectorInterface
    {
        $cfg = $this->em->getRepository(SourceConfig::class)->findOneBy(['tenantId' => $tenantId, 'enabled' => true]);
        if (!$cfg instanceof SourceConfig) {
            return null;
        }
        return match ($cfg->getType()) {
            'demo' => new DemoConnector($this->outageFlag),
            'rest' => $this->rest($cfg),
            'sql' => $this->sql($cfg),
            'excel' => new LocalCatalogueConnector($this->snapshots, $tenantId),
            default => null,
        };
    }

    private function sql(SourceConfig $cfg): SqlConnector
    {
        $dsn = (string) $cfg->getBaseUrl();
        if (!str_starts_with($dsn, 'mysql:')) { throw new \RuntimeException('Only mysql: DSNs are allowed for SQL sources.'); }
        $c = $cfg->getConfig();
        $pass = $cfg->getSecretEnc() ? $this->secrets->decrypt($cfg->getSecretEnc()) : null;
        try {
            // Dedicated read-only database account; short connect timeout so a dead shop PC fails fast.
            $pdo = new \PDO($dsn, (string) ($c['user'] ?? ''), $pass, [\PDO::ATTR_TIMEOUT => 2, \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        } catch (\PDOException $e) {
            throw new \App\Lookup\SourceUnavailableException('Source database unreachable', 0, $e);
        }
        return new SqlConnector($pdo, (array) ($c['mapping'] ?? []));
    }

    private function rest(SourceConfig $cfg): RestApiConnector
    {
        $url = (string) $cfg->getBaseUrl();
        $host = parse_url($url, PHP_URL_HOST) ?: '';
        $https = str_starts_with($url, 'https://');
        if (!$https && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            throw new \RuntimeException('Source URL must use https.');
        }
        $key = $cfg->getSecretEnc() ? $this->secrets->decrypt($cfg->getSecretEnc()) : null;
        return new RestApiConnector($this->http, $url, $key);
    }
}
