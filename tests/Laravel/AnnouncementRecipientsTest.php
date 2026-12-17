<?php

namespace Shirahcan\GrowthClient\Tests\Laravel;

use Orchestra\Testbench\TestCase;
use Shirahcan\GrowthClient\Facts\FactsUnavailable;
use Shirahcan\GrowthClient\GrowthClientServiceProvider;
use Shirahcan\GrowthClient\Laravel\GrowthRoutes;
use Shirahcan\GrowthClient\Segments\AnnouncementRecipientsAdapter;
use Shirahcan\GrowthClient\WebhookSignature;

/** The people an announcement's email goes to, named by the product, signed, a page at a time (2026-12-17). */
class AnnouncementRecipientsTest extends TestCase
{
    private const SECRET = 'c2VjcmV0LWZvci10ZXN0cy1vbmx5LTMyLWJ5dGVzISE=';

    protected function getPackageProviders($app): array
    {
        return [GrowthClientServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('growth-client.callback_secret', self::SECRET);
        $app['config']->set('growth-client.announcement_recipients', RecipientsTestAdapter::class);
    }

    protected function defineRoutes($router): void
    {
        GrowthRoutes::webhookRoute('/webhooks/growth-service');
    }

    protected function setUp(): void
    {
        parent::setUp();
        RecipientsTestAdapter::$fail = false;
    }

    private function ask(array $body, ?string $signature = null)
    {
        $raw = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/webhooks/growth-service/announcements/recipients', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GROWTH_SIGNATURE' => $signature ?? WebhookSignature::sign($raw, $ts, base64_decode(self::SECRET)),
            'HTTP_X_GROWTH_TIMESTAMP' => $ts,
        ], $raw);
    }

    public function test_a_signed_call_gets_a_page_of_people_and_bad_addresses_are_dropped(): void
    {
        $this->ask(['target' => ['mode' => 'specific', 'include' => [['type' => 'segment', 'segment' => 'consultants']], 'exclude' => []], 'page' => 2, 'per_page' => 2])
            ->assertOk()
            ->assertJsonPath('data.people', [['email' => 'ana@example.com', 'name' => 'Ana']])
            ->assertJsonPath('data.more', true);
        $this->assertSame([2, 2], RecipientsTestAdapter::$asked);
    }

    public function test_unsigned_bad_target_bad_page_and_unavailable(): void
    {
        $this->ask(['target' => ['mode' => 'all']], 'bad')->assertStatus(401);
        $this->ask(['target' => ['mode' => 'everyone']])->assertStatus(422);
        $this->ask(['target' => ['mode' => 'all', 'include' => [], 'exclude' => []], 'per_page' => 5000])->assertStatus(422);

        RecipientsTestAdapter::$fail = true;
        $this->ask(['target' => ['mode' => 'all', 'include' => [], 'exclude' => []]])->assertStatus(503);
    }
}

class RecipientsTestAdapter implements AnnouncementRecipientsAdapter
{
    public static bool $fail = false;

    /** @var list<int> */
    public static array $asked = [];

    public function recipients(array $target, int $page, int $perPage): array
    {
        if (self::$fail) {
            throw new FactsUnavailable('The users table could not be read.');
        }
        self::$asked = [$page, $perPage];

        return ['people' => [['email' => 'ana@example.com', 'name' => 'Ana'], ['email' => 'not-an-address', 'name' => 'X']], 'more' => true];
    }
}
