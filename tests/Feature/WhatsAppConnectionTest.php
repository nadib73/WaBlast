<?php

namespace Tests\Feature;

use App\Contracts\WhatsAppGateway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class WhatsAppConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['wa.driver' => 'waha']);
    }

    public function test_index_does_not_restart_session_when_waiting_for_qr_scan(): void
    {
        $user = User::factory()->create();

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('status')->once()->andReturn([
                'connected' => false,
                'status' => 'SCAN_QR_CODE',
                'needs_start' => false,
                'raw' => [],
            ]);
            $mock->shouldNotReceive('start');
            $mock->shouldReceive('qr')->once()->andReturn('data:image/png;base64,AAA');
        });

        $response = $this->actingAs($user)->get(route('whatsapp.index'));

        $response->assertOk();
        $response->assertSee('data:image/png;base64,AAA', false);
    }

    public function test_index_starts_session_automatically_when_session_is_missing_or_stopped(): void
    {
        $user = User::factory()->create();

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('status')->twice()->andReturn(
                ['connected' => false, 'status' => 'Belum ada sesi', 'needs_start' => true, 'raw' => []],
                ['connected' => false, 'status' => 'STARTING', 'needs_start' => false, 'raw' => []],
            );
            $mock->shouldReceive('start')->once()->andReturn(['ok' => true, 'message' => 'Started', 'raw' => []]);
            $mock->shouldNotReceive('qr');
        });

        $this->actingAs($user)->get(route('whatsapp.index'))->assertOk();
    }

    public function test_status_endpoint_returns_json_with_qr_when_scanning(): void
    {
        $user = User::factory()->create();

        $this->mock(WhatsAppGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('status')->once()->andReturn([
                'connected' => false,
                'status' => 'SCAN_QR_CODE',
                'needs_start' => false,
                'raw' => [],
            ]);
            $mock->shouldReceive('qr')->once()->andReturn('data:image/png;base64,QR123');
        });

        $this->actingAs($user)
            ->getJson(route('whatsapp.status'))
            ->assertOk()
            ->assertExactJson([
                'connected' => false,
                'status' => 'SCAN_QR_CODE',
                'qr' => 'data:image/png;base64,QR123',
            ]);
    }
}
