<?php
namespace App\Connector;

use App\Lookup\ConnectorInterface;
use App\Lookup\ProductData;
use App\Lookup\SourceUnavailableException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Read-only client for the "Natro Lookup API v1" contract (PROPOSED by this project, see README).
 * It is not an existing ERP API. The ERP needs an adapter that exposes it.
 *   GET {base}/v1/products/by-barcode/{barcode}  -> 200 product | 404
 *   GET {base}/v1/products?q={text}&limit={n}     -> 200 {"items":[product...]}
 * product: {barcode,name,aliases?,mrp?,sellingPrice?,unit?,stock?,asOf?}
 */
final class RestApiConnector implements ConnectorInterface
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
    ) {}

    public function findByBarcode(string $barcode, float $timeoutSeconds): ?ProductData
    {
        $res = $this->get('/v1/products/by-barcode/'.rawurlencode($barcode), [], $timeoutSeconds);
        return $res === null ? null : $this->map($res);
    }

    public function search(string $text, int $limit, float $timeoutSeconds): array
    {
        $res = $this->get('/v1/products', ['q' => $text, 'limit' => $limit], $timeoutSeconds);
        $items = is_array($res['items'] ?? null) ? $res['items'] : [];
        return array_map(fn (array $i) => $this->map($i), array_slice($items, 0, $limit));
    }

    private function get(string $path, array $query, float $timeout): ?array
    {
        $headers = ['Accept' => 'application/json'];
        if ($this->apiKey) { $headers['Authorization'] = 'Bearer '.$this->apiKey; }
        try {
            $r = $this->http->request('GET', rtrim($this->baseUrl, '/').$path, [
                'query' => $query, 'headers' => $headers, 'timeout' => $timeout, 'max_duration' => $timeout,
            ]);
            $code = $r->getStatusCode();
            if ($code === 404) { return null; }
            if ($code !== 200) { throw new SourceUnavailableException('Source returned HTTP '.$code); }
            return $r->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new SourceUnavailableException('Source unreachable', 0, $e);
        }
    }

    private function map(array $i): ProductData
    {
        $money = static fn ($v) => $v === null || $v === '' ? null : (string) $v;
        $asOf = null;
        if (!empty($i['asOf'])) {
            try { $asOf = new \DateTimeImmutable((string) $i['asOf']); } catch (\Exception) {}
        }
        return new ProductData(
            (string) ($i['barcode'] ?? ''), (string) ($i['name'] ?? ''), $money($i['mrp'] ?? null), $money($i['sellingPrice'] ?? null),
            isset($i['unit']) ? (string) $i['unit'] : null, isset($i['stock']) ? (string) $i['stock'] : null, $asOf,
            array_values(array_filter(array_map('strval', (array) ($i['aliases'] ?? [])))),
        );
    }
}
