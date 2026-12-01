<?php

namespace Tests\Feature;

use App\Services\WhatsApp\LocalGatewayProcess;
use App\Services\WhatsApp\WahaGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class WahaGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'wa.driver' => 'waha',
            'wa.waha.base_url' => 'http://waha.test',
            'wa.waha.api_key' => 'secret-key',
            'wa.waha.session' => 'default',
            'wa.waha.timeout' => 10,
        ]);

        Http::preventStrayRequests();
    }

    public function test_status_reports_connected_when_working(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/default' => Http::response([
                'name' => 'default',
                'status' => 'WORKING',
            ], 200),
        ]);

        $status = (new WahaGateway)->status();

        $this->assertTrue($status['connected']);
        $this->assertSame('WORKING', $status['status']);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://waha.test/api/sessions/default'
            && $request->hasHeader('X-Api-Key', 'secret-key'));
    }

    public function test_status_reports_missing_session(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/default' => Http::response(['message' => 'Not Found'], 404),
        ]);

        $status = (new WahaGateway)->status();

        $this->assertFalse($status['connected']);
        $this->assertTrue($status['needs_start']);
        $this->assertSame('Belum ada sesi', $status['status']);
    }

    public function test_start_skips_restart_when_session_is_already_scanning_qr(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/default' => Http::response(['name' => 'default', 'status' => 'SCAN_QR_CODE'], 200),
        ]);

        $result = (new WahaGateway)->start();

        $this->assertTrue($result['ok']);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
    }

    public function test_qr_returns_data_uri_from_png(): void
    {
        Http::fake([
            'http://waha.test/api/default/auth/qr' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png']),
        ]);

        $qr = (new WahaGateway)->qr();

        $this->assertSame('data:image/png;base64,'.base64_encode('PNGDATA'), $qr);
    }

    public function test_start_creates_session_when_missing(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/default' => Http::response(['message' => 'Not Found'], 404),
            'http://waha.test/api/sessions' => Http::response(['name' => 'default', 'status' => 'STARTING'], 201),
        ]);

        $result = (new WahaGateway)->start();

        $this->assertTrue($result['ok']);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://waha.test/api/sessions'
            && $request->method() === 'POST'
            && $request['name'] === 'default');
    }

    public function test_start_uses_start_endpoint_when_session_exists(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/default' => Http::response(['name' => 'default', 'status' => 'STOPPED'], 200),
            'http://waha.test/api/sessions/default/start' => Http::response(['name' => 'default', 'status' => 'STARTING'], 201),
        ]);

        $result = (new WahaGateway)->start();

        $this->assertTrue($result['ok']);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://waha.test/api/sessions/default/start'
            && $request->method() === 'POST');
    }

    public function test_logout_calls_logout_endpoint(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/default/logout' => Http::response([], 200),
        ]);

        $result = (new WahaGateway)->logout();

        $this->assertTrue($result['ok']);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://waha.test/api/sessions/default/logout'
            && $request->method() === 'POST');
    }

    public function test_send_posts_correct_payload(): void
    {
        Http::fake([
            'http://waha.test/api/sendText' => Http::response(['id' => 'msg-1'], 201),
        ]);

        $result = (new WahaGateway)->send('081234567890', 'Halo dunia');

        $this->assertTrue($result->ok);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://waha.test/api/sendText'
            && $request->method() === 'POST'
            && $request['session'] === 'default'
            && $request['chatId'] === '6281234567890@c.us'
            && $request['text'] === 'Halo dunia');
    }

    public function test_send_returns_error_message_on_failure(): void
    {
        Http::fake([
            'http://waha.test/api/sendText' => Http::response(['message' => 'Number not on WhatsApp'], 422),
        ]);

        $result = (new WahaGateway)->send('081234567890', 'Halo');

        $this->assertFalse($result->ok);
        $this->assertSame('Number not on WhatsApp', $result->error);
    }

    public function test_status_retries_after_auto_starting_local_gateway_on_connection_failure(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/default' => Http::sequence()
                ->pushFailedConnection('Connection refused')
                ->push(['name' => 'default', 'status' => 'SCAN_QR_CODE'], 200),
        ]);

        $localGateway = Mockery::mock(LocalGatewayProcess::class);
        $localGateway->shouldReceive('ensureRunning')
            ->once()
            ->with('http://waha.test')
            ->andReturn(true);

        $status = (new WahaGateway($localGateway))->status();

        $this->assertFalse($status['connected']);
        $this->assertSame('SCAN_QR_CODE', $status['status']);
        Http::assertSentCount(2);
    }

    public function test_gateway_supports_explicit_custom_session_name(): void
    {
        Http::fake([
            'http://waha.test/api/sessions/marketing-2' => Http::response([
                'name' => 'marketing-2',
                'status' => 'WORKING',
            ], 200),
            'http://waha.test/api/sendText' => Http::response(['id' => 'msg-2'], 201),
        ]);

        $gateway = new WahaGateway;

        $status = $gateway->status('marketing-2');
        $this->assertTrue($status['connected']);

        $sent = $gateway->send('081234567890', 'Tes Multi', 'marketing-2');
        $this->assertTrue($sent->ok);

        Http::assertSent(fn (Request $request) => $request->url() === 'http://waha.test/api/sendText'
            && $request['session'] === 'marketing-2');
    }
}
