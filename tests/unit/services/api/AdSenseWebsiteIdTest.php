<?php

namespace ContAI\Tests\Unit\Services\Api;

use ContaiAdSenseRestController;
use ContaiConfig;
use ContaiHTTPClientService;
use ContaiHTTPResponse;
use ContaiOnePlatformAuthService;
use ContaiOnePlatformClient;
use ContaiRateLimiter;
use ContaiRequestLogger;
use Mockery;
use PHPUnit\Framework\TestCase;
use WP_Mock;

require_once __DIR__ . '/../../../../includes/services/adsense/ContaiAdSenseRestController.php';

/** #271: the four AdSense writes carry website_id, which the API requires. */
class AdSenseWebsiteIdTest extends TestCase {

    private array $urls = [];

    public function setUp(): void {
        parent::setUp();
        WP_Mock::setUp();
        WP_Mock::userFunction('home_url')->andReturn('https://site.test');
        WP_Mock::userFunction('get_option')->andReturnUsing(fn($name, $default = false) => $default);
        WP_Mock::userFunction('update_option')->andReturn(true);
        WP_Mock::userFunction('is_wp_error')->andReturn(false);
    }

    public function tearDown(): void {
        WP_Mock::tearDown();
        Mockery::close();
        parent::tearDown();
    }

    private function controller(): ContaiAdSenseRestController {
        $auth = Mockery::mock(ContaiOnePlatformAuthService::class);
        $auth->shouldReceive('getAuthHeaders')->andReturn([]);
        $limiter = Mockery::mock(ContaiRateLimiter::class);
        $limiter->shouldReceive('allow')->andReturn(true);
        $config = Mockery::mock(ContaiConfig::class);
        $config->shouldReceive('getMaxRetries')->andReturn(1);
        $config->shouldReceive('getApiBaseUrl')->andReturn('https://api.example.test/api/v1');

        $ok = new ContaiHTTPResponse(200, '{"success":true}', [], null);
        $http = Mockery::mock(ContaiHTTPClientService::class);
        foreach (['post', 'delete'] as $method) {
            $http->shouldReceive($method)->andReturnUsing(function ($url) use ($ok) {
                $this->urls[] = $url;
                return $ok;
            });
        }

        $client = new ContaiOnePlatformClient(
            $auth,
            $http,
            $limiter,
            Mockery::mock(ContaiRequestLogger::class)->shouldIgnoreMissing(),
            $config
        );

        return new class($client) extends ContaiAdSenseRestController {
            private ContaiOnePlatformClient $client;

            public function __construct(ContaiOnePlatformClient $client) {
                $this->client = $client;
            }

            protected function api_client(): ContaiOnePlatformClient {
                return $this->client;
            }

            protected function get_website_id() {
                return 'w1';
            }
        };
    }

    public function test_every_write_sends_the_website_id(): void {
        $controller = $this->controller();
        $request = new \WP_REST_Request();

        $controller->connect($request);
        $controller->disconnect($request);
        $controller->revoke($request);
        $controller->sync_sites($request);

        $base = 'https://api.example.test/api/v1/adsense/';
        $this->assertSame([
            $base . 'connect?website_id=w1',
            $base . 'disconnect?website_id=w1',
            $base . 'oauth/revoke?website_id=w1',
            $base . 'sites/sync?website_id=w1',
        ], $this->urls);
    }
}
