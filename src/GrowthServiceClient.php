<?php

namespace Shirahcan\GrowthClient;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Shirahcan\GrowthClient\Exceptions\GrowthNotFound;
use Shirahcan\GrowthClient\Exceptions\GrowthRequestRejected;
use Shirahcan\GrowthClient\Exceptions\GrowthServiceException;
use Shirahcan\GrowthClient\Exceptions\GrowthServiceUnavailable;

/**
 * Talks to growth-service over loopback with this product's Bearer key.
 *
 * source: calendar-client `CalendarServiceClient` (one `send`, one error translation, typed
 * exceptions), adapted to growth-service's two envelopes: the house shape
 * `{success, message, data, errors?}` and the F1 refusal shape `{error, message}`.
 */
class GrowthServiceClient implements GrowthClient
{
    private ?string $asProduct = null;

    public function __construct(
        private string $baseUrl,
        private string $trustKey,
        private int $timeout = 10,
        private ?Guzzle $http = null,
        private string $estateKey = '',
    ) {
        $this->http ??= new Guzzle(['base_uri' => rtrim($this->baseUrl, '/').'/', 'timeout' => $this->timeout]);
    }

    /** @var (callable(): ?string)|null */
    private $mailHold = null;

    /** Where the current test-mail hold comes from ({@see Delivery\MailHoldAdapter::current()}); null = never held. */
    public function holdMailWith(?callable $current): static
    {
        $this->mailHold = $current;

        return $this;
    }

    /** @return array<string, string> the hold header for this request, when the product is holding mail */
    private function holdHeader(): array
    {
        if ($this->mailHold === null) {
            return [];
        }
        $hold = ($this->mailHold)();

        return is_string($hold) && $hold !== '' && strlen($hold) <= 255 ? [Delivery\MailHoldAdapter::HEADER => $hold] : [];
    }

    /**
     * The proxy's door (G2b): one whitelisted call, answered with the service's own status and body so
     * a 422 lands beside its field. Only transport failures throw. `$estate` sends the estate key
     * (needed for `?as_product=`); a product that holds none gets {@see Exceptions\EstateKeyNotConfigured}.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array{status: int, body: array<string, mixed>}
     */
    /** @param int|null $timeout seconds for THIS call only (a slow row, e.g. an AI draft); null keeps the client's default */
    public function forward(string $method, string $path, array $query = [], array $body = [], bool $estate = false, ?int $timeout = null): array
    {
        if ($estate && $this->estateKey === '') {
            throw new Exceptions\EstateKeyNotConfigured();
        }

        $options = [
            'headers' => ['Authorization' => 'Bearer '.($estate ? $this->estateKey : $this->trustKey), 'Accept' => 'application/json'] + $this->holdHeader(),
            'http_errors' => false,
        ];
        if ($timeout !== null) {
            $options['timeout'] = $timeout;
        }
        if ($query !== []) {
            $options['query'] = $query;
        }
        if ($method !== 'GET' && $body !== []) {
            $options['json'] = $body;
        }

        try {
            $response = $this->http->request($method, ltrim($path, '/'), $options);
        } catch (ConnectException $e) {
            throw new GrowthServiceUnavailable('growth-service is unreachable: '.$e->getMessage(), 'unreachable', 0);
        } catch (GuzzleException $e) {
            throw new GrowthServiceUnavailable('growth-service request failed: '.$e->getMessage(), 'transport', 0);
        }

        $json = json_decode((string) $response->getBody(), true);

        return ['status' => $response->getStatusCode(), 'body' => is_array($json) ? $json : []];
    }

    public function uploadMedia(string $path, string $name, string $origin, array $actor, ?string $alt = null, ?string $sourceUrl = null): array
    {
        // A picture is at most the platform's 5 MB, so its bytes travel as a string: no handle to keep open or close.
        $bytes = is_file($path) ? @file_get_contents($path) : false;
        if ($bytes === false) {
            throw new GrowthServiceUnavailable("The picture at [{$path}] could not be read.", 'unreadable_file', 0);
        }

        $parts = [
            ['name' => 'image', 'contents' => $bytes, 'filename' => $name],
            ['name' => 'origin', 'contents' => $origin],
            ['name' => 'actor[ref]', 'contents' => (string) ($actor['ref'] ?? '')],
            ['name' => 'actor[name]', 'contents' => (string) ($actor['name'] ?? '')],
        ];
        foreach (['alt' => $alt, 'source_url' => $sourceUrl] as $field => $value) {
            if ($value !== null && $value !== '') {
                $parts[] = ['name' => $field, 'contents' => $value];
            }
        }

        $options = [
            'headers' => ['Authorization' => 'Bearer '.$this->trustKey, 'Accept' => 'application/json'],
            'http_errors' => false,
            'multipart' => $parts,
            // documents-service re-encodes the picture: give the upload room beyond the client's default.
            'timeout' => max($this->timeout, 60),
        ];
        if ($this->asProduct !== null) {
            $options['query'] = ['as_product' => $this->asProduct];
        }

        try {
            $response = $this->http->request('POST', 'api/v1/media', $options);
        } catch (ConnectException $e) {
            throw new GrowthServiceUnavailable('growth-service is unreachable: '.$e->getMessage(), 'unreachable', 0);
        } catch (GuzzleException $e) {
            throw new GrowthServiceUnavailable('growth-service request failed: '.$e->getMessage(), 'transport', 0);
        }

        $json = json_decode((string) $response->getBody(), true);
        $json = is_array($json) ? $json : [];
        $status = $response->getStatusCode();

        if ($status >= 200 && $status < 300) {
            return (array) ($json['data'] ?? []);
        }

        throw self::errorFor($response, $json);
    }

    public function uploadLandingFile(string $pageUuid, string $path, string $name, string $origin, array $actor): array
    {
        // A file is at most the platform's 5 MB, so its bytes travel as a string, as a picture's do.
        $bytes = is_file($path) ? @file_get_contents($path) : false;
        if ($bytes === false) {
            throw new GrowthServiceUnavailable("The file at [{$path}] could not be read.", 'unreadable_file', 0);
        }

        $options = [
            'headers' => ['Authorization' => 'Bearer '.$this->trustKey, 'Accept' => 'application/json'],
            'http_errors' => false,
            'multipart' => [
                ['name' => 'file', 'contents' => $bytes, 'filename' => $name],
                ['name' => 'origin', 'contents' => $origin],
                ['name' => 'actor[ref]', 'contents' => (string) ($actor['ref'] ?? '')],
                ['name' => 'actor[name]', 'contents' => (string) ($actor['name'] ?? '')],
            ],
            'timeout' => max($this->timeout, 60),
        ];
        if ($this->asProduct !== null) {
            $options['query'] = ['as_product' => $this->asProduct];
        }

        try {
            $response = $this->http->request('POST', 'api/v1/landing-pages/'.rawurlencode($pageUuid).'/file', $options);
        } catch (ConnectException $e) {
            throw new GrowthServiceUnavailable('growth-service is unreachable: '.$e->getMessage(), 'unreachable', 0);
        } catch (GuzzleException $e) {
            throw new GrowthServiceUnavailable('growth-service request failed: '.$e->getMessage(), 'transport', 0);
        }

        $json = json_decode((string) $response->getBody(), true);
        $json = is_array($json) ? $json : [];
        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return (array) ($json['data'] ?? []);
        }

        throw self::errorFor($response, $json);
    }

    public function whoami(): array
    {
        $json = $this->send('GET', 'api/v1/whoami');

        return [
            'product' => (string) ($json['product'] ?? ''),
            'acting_product' => isset($json['acting_product']) ? (string) $json['acting_product'] : null,
        ];
    }

    public function planIdeas(?string $month = null): array
    {
        // No client-side check: the service is the authority, and it reads a malformed month as this month.
        return $this->send('GET', 'api/v1/plan/ideas', $month !== null ? ['month' => $month] : []);
    }

    public function planRadar(): array
    {
        $data = $this->send('GET', 'api/v1/plan/radar');

        return ['signals' => array_values((array) ($data['signals'] ?? []))];
    }

    public function watchedSources(): array
    {
        $data = $this->send('GET', 'api/v1/watched-sources');

        return ['sources' => array_values((array) ($data['sources'] ?? []))];
    }

    /**
     * Views the product counted (G6a1): each a visitor HASH the product made, never an IP or a browser string.
     * Insert-or-ignore on the service, so a resend never double counts.
     *
     * @param  list<array{page_kind: string, page_ref: string, visitor_hash: string, viewed_on: string, referrer_host?: ?string, utm_source?: ?string, source_class?: ?string}>  $events  at most 500
     * @return array{received: int, added: int}
     */
    public function recordViews(array $events): array
    {
        $data = $this->send('POST', 'api/v1/views', ['events' => array_values($events)]);

        return ['received' => (int) ($data['received'] ?? 0), 'added' => (int) ($data['added'] ?? 0)];
    }

    /**
     * What visitors did on a page (growth-service 2026-12-16): an engaged read, the call to action, a share, a source
     * link. Insert-or-ignore on the service (one per visitor, page, kind, target and day), so a resend never double counts.
     *
     * @param  list<array{page_kind: string, page_ref: string, visitor_hash: string, kind: string, target?: string, occurred_on: string}>  $events  at most 500
     * @return array{received: int, added: int}
     */
    public function recordEngagement(array $events): array
    {
        $data = $this->send('POST', 'api/v1/engagement', ['events' => array_values($events)]);

        return ['received' => (int) ($data['received'] ?? 0), 'added' => (int) ($data['added'] ?? 0)];
    }

    /** The Results tab's numbers for a period: 30d, month or quarter (G6a1). */
    public function results(string $period = '30d'): array
    {
        return $this->send('GET', 'api/v1/results', ['period' => $period]);
    }

    /**
     * The estate overview (G2f): every product's Growth counts side by side. Sent with the ESTATE key only, because a
     * product key is refused; throws EstateKeyNotConfigured when this install holds no estate key.
     *
     * @return array{period: string, from: string, products: list<array<string, mixed>>, estate: array<string, int>, not_here: array<string, string>}
     */
    public function estateOverview(string $period = '30d'): array
    {
        $answer = $this->forward('GET', 'api/v1/estate/overview', ['period' => $period], estate: true);
        if ($answer['status'] !== 200) {
            throw new GrowthServiceException((string) ($answer['body']['message'] ?? 'The estate overview could not be read.'), 'http_'.$answer['status'], $answer['status']);
        }

        return (array) ($answer['body']['data'] ?? []);
    }

    /** @param list<string> $slugs  @return array<string, array{readers: int, subscribers: int}> */
    public function resultsForPosts(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }

        return (array) ($this->send('GET', 'api/v1/results/posts', ['slugs' => array_values($slugs)])['posts'] ?? []);
    }

    /**
     * The AI assistant hosts a referrer is matched against (the product's own list, mirrored on save).
     *
     * @param  list<string>  $aiHosts
     * @param  array{ref: string, name?: string}  $actor
     */
    public function putResultsSettings(array $aiHosts, array $actor): array
    {
        return $this->send('PUT', 'api/v1/settings/results', ['ai_hosts' => array_values($aiHosts), 'actor' => $actor]);
    }

    public function purgeTestData(array $actors, array $emails = []): array
    {
        if ($actors === [] && $emails === []) {
            return ['posts' => 0, 'campaigns' => 0, 'templates' => 0, 'templates_retired' => 0, 'pictures' => 0, 'landing_pages' => 0];
        }
        $body = $actors !== [] ? ['actors' => array_values(array_unique($actors))] : [];
        if ($emails !== []) {
            $body['emails'] = array_values(array_unique(array_slice($emails, 0, 200)));
        }

        return (array) ($this->send('POST', 'api/v1/test-data/purge', $body)['removed'] ?? []);
    }

    public function asProduct(string $product): static
    {
        $clone = clone $this;
        $clone->asProduct = $product;

        return $clone;
    }

    /**
     * One request, one translation. Returns the house envelope's `data`, or the whole body for the few
     * F1 routes that answer bare JSON (whoami).
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    protected function send(string $method, string $path, array $body = []): array
    {
        $query = $this->asProduct !== null ? ['as_product' => $this->asProduct] : [];
        $options = ['headers' => ['Authorization' => 'Bearer '.$this->trustKey, 'Accept' => 'application/json'] + $this->holdHeader(), 'http_errors' => false];

        if ($method === 'GET') {
            $query += $body;
        } elseif ($body !== []) {
            $options['json'] = $body;
        }
        if ($query !== []) {
            $options['query'] = $query;
        }

        try {
            $response = $this->http->request($method, $path, $options);
        } catch (ConnectException $e) {
            throw new GrowthServiceUnavailable('growth-service is unreachable: '.$e->getMessage(), 'unreachable', 0);
        } catch (GuzzleException $e) {
            throw new GrowthServiceUnavailable('growth-service request failed: '.$e->getMessage(), 'transport', 0);
        }

        $json = json_decode((string) $response->getBody(), true);
        $json = is_array($json) ? $json : [];
        $status = $response->getStatusCode();

        if ($status >= 200 && $status < 300) {
            return array_key_exists('success', $json) && array_key_exists('data', $json)
                ? (array) ($json['data'] ?? [])
                : $json;
        }

        throw self::errorFor($response, $json);
    }

    /**
     * ONE translation from the service's answers to the typed exceptions.
     *
     * @param  array<string, mixed>  $json
     */
    public static function errorFor(ResponseInterface $response, array $json): GrowthServiceException
    {
        $status = $response->getStatusCode();
        $code = is_string($json['error'] ?? null) ? $json['error'] : null;
        $message = (string) ($json['message'] ?? "growth-service answered {$status}");
        $errors = is_array($json['errors'] ?? null) ? $json['errors'] : [];

        return match (true) {
            $status === 404 => new GrowthNotFound($message, $code ?? 'not_found', $status),
            $status >= 500 || $status === 429 => new GrowthServiceUnavailable($message, $code ?? 'server_error', $status),
            in_array($status, [409, 422], true) => new GrowthRequestRejected($message, $code ?? ($status === 409 ? 'conflict' : 'invalid'), $status, $errors),
            // 401: this product's key is missing, wrong or revoked. 403: a product key named another
            // product. Both are deployment or programming faults: reported, never shown as-is.
            default => new GrowthServiceException($message, $code ?? 'unexpected', $status, $errors),
        };
    }
}
