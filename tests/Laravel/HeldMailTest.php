<?php

namespace Shirahcan\GrowthClient\Tests\Laravel;

use Orchestra\Testbench\TestCase;
use RuntimeException;
use Shirahcan\GrowthClient\Delivery\MailHoldAdapter;
use Shirahcan\GrowthClient\GrowthClientServiceProvider;
use Shirahcan\GrowthClient\Laravel\GrowthRoutes;
use Shirahcan\GrowthClient\WebhookSignature;

/** An email growth-service held for the product's test work reaches the product's adapter, signed, and only then. */
class HeldMailTest extends TestCase
{
    private const SECRET = 'c2VjcmV0LWZvci10ZXN0cy1vbmx5LTMyLWJ5dGVzISE=';

    /** @var list<array{0: string, 1: array}> */
    public static array $filed = [];

    protected function getPackageProviders($app): array
    {
        return [GrowthClientServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('growth-client.callback_secret', self::SECRET);
        $app['config']->set('growth-client.mail_hold', HeldMailTestAdapter::class);
    }

    protected function defineRoutes($router): void
    {
        GrowthRoutes::webhookRoute('/webhooks/growth-service');
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::$filed = [];
    }

    private function send(array $body, ?string $signature = null)
    {
        $raw = json_encode($body);
        $ts = (string) time();

        return $this->call('POST', '/webhooks/growth-service/held-mail', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_GROWTH_SIGNATURE' => $signature ?? WebhookSignature::sign($raw, $ts, base64_decode(self::SECRET)),
            'HTTP_X_GROWTH_TIMESTAMP' => $ts,
        ], $raw);
    }

    public function test_a_held_email_reaches_the_adapter(): void
    {
        $this->send(['hold' => 'ok', 'to' => 'maria@example.com', 'subject' => '[Test] Hello', 'html' => '<p>Hi</p>', 'text' => 'Hi', 'kind' => 'test_send'])
            ->assertOk()->assertJsonPath('data.filed', true);

        $this->assertSame('ok', self::$filed[0][0]);
        $this->assertSame('maria@example.com', self::$filed[0][1]['to']);
        $this->assertSame('test_send', self::$filed[0][1]['kind']);
    }

    public function test_unsigned_bad_or_refused_mail_is_not_filed(): void
    {
        $this->send(['hold' => 'ok', 'to' => 'maria@example.com'], 'nope')->assertStatus(401);
        $this->send(['hold' => '', 'to' => 'maria@example.com'])->assertStatus(422);
        $this->send(['hold' => 'ok', 'to' => 'not-an-address'])->assertStatus(422);
        $this->send(['hold' => 'forged', 'to' => 'maria@example.com'])->assertStatus(422);

        $this->assertSame([], self::$filed);
    }
}

class HeldMailTestAdapter implements MailHoldAdapter
{
    public function current(): ?string
    {
        return null;
    }

    public function file(string $hold, array $email): void
    {
        if ($hold !== 'ok') {
            throw new RuntimeException('not my hold');
        }
        HeldMailTest::$filed[] = [$hold, $email];
    }
}
