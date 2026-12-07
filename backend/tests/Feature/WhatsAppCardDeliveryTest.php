<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use App\Services\EcardRendererService;
use App\Services\MessagingService;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class WhatsAppCardDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_invitation_card_png_is_sent_before_the_text_message(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $this->liveWhatsAppSettings();

        $png = $this->tinyPng();
        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldReceive('cardPng')->once()->andReturn($png);
        $this->app->instance(EcardRendererService::class, $renderer);

        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA-1'], 200),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.TEXT']]], 200),
        ]);

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'whatsapp');

        $this->assertTrue($result['sent']);

        // Media upload, then the card image, then the text: exact order matters.
        Http::assertSentInOrder([
            fn (Request $request): bool => $request->method() === 'POST'
                && str_ends_with($request->url(), '/media')
                && str_contains($request->body(), 'name="messaging_product"')
                && str_contains($request->body(), 'filename="invitation-card.png"')
                && str_starts_with($request->body(), '--'),
            fn (Request $request): bool => str_ends_with($request->url(), '/messages')
                && $request['type'] === 'image'
                && $request->data()['image']['id'] === 'MEDIA-1',
            fn (Request $request): bool => str_ends_with($request->url(), '/messages')
                && $request['type'] === 'text'
                && str_contains($request->data()['text']['body'], 'Chiamaka Balogun'),
        ]);

        Http::assertSentCount(3);

        $this->assertSame('sent', $guest->refresh()->status);
    }

    public function test_a_failed_media_upload_stops_before_any_message_is_sent(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $this->liveWhatsAppSettings();

        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldReceive('cardPng')->once()->andReturn($this->tinyPng());
        $this->app->instance(EcardRendererService::class, $renderer);

        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['error' => ['message' => 'bad file']], 400),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.TEXT']]], 200),
        ]);

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'whatsapp');

        $this->assertFalse($result['sent']);
        $this->assertStringContainsString('WhatsApp media upload error', (string) $result['error']);

        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages'));
    }

    public function test_the_log_driver_never_rasterises_or_calls_meta(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);

        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldNotReceive('cardPng');
        $this->app->instance(EcardRendererService::class, $renderer);

        Http::fake();

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'whatsapp');

        $this->assertTrue($result['sent']);
        Http::assertNothingSent();
    }

    private function liveWhatsAppSettings(): void
    {
        app(PlatformSettings::class)->update([
            'messaging.driver' => 'live',
            'whatsapp.phone_number_id' => '1196413973562290',
            'whatsapp.token' => 'test-token',
            'sms.country_code' => '255',
        ]);
    }

    private function tinyPng(): string
    {
        $image = imagecreatetruecolor(2, 2);
        imagefill($image, 0, 0, imagecolorallocate($image, 21, 43, 34));
        ob_start();
        imagepng($image);
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return $binary;
    }

    private function event(): Event
    {
        return Event::create([
            'user_id' => $this->organizer()->id,
            'title' => 'Gala Night',
            'category' => 'Gala',
            'host_name' => 'Amara',
            'event_date' => Carbon::today()->toDateString(),
            'start_time' => '18:00',
            'venue' => 'City Hall',
            'total_seats' => 100,
            'total_tables' => 10,
        ]);
    }

    private function organizer(): User
    {
        return User::create([
            'name' => 'Amara Okafor',
            'email' => 'amara@example.com',
            'password' => 'secret1234',
            'role' => 'organizer',
            'status' => 'active',
            'must_change_password' => false,
        ]);
    }

    private function guest(Event $event): Guest
    {
        return Guest::create([
            'event_id' => $event->id,
            'name' => 'Chiamaka Balogun',
            'phone' => '+255 700 000 000',
            'table_number' => 6,
            'seat_number' => 1,
            'card_type' => 'double',
            'status' => 'pending',
        ]);
    }
}
