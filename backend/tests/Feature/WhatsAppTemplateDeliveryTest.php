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

class WhatsAppTemplateDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_approved_template_replaces_the_free_form_messages(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $this->templateSettings();

        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldReceive('cardPng')->once()->andReturn($this->tinyPng());
        $this->app->instance(EcardRendererService::class, $renderer);

        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA-TPL'], 200),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.TPL']]], 200),
        ]);

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'whatsapp');

        $this->assertTrue($result['sent']);
        Http::assertSentCount(2);

        Http::assertSent(function (Request $request) use ($guest): bool {
            if (! str_ends_with($request->url(), '/messages')) {
                return false;
            }

            $components = $request['template']['components'] ?? [];
            $params = $components[1]['parameters'] ?? [];

            return $request['type'] === 'template'
                && $request['template']['name'] === 'fahari_invitation'
                && $request['template']['language']['code'] === 'en_US'
                && $components[0]['parameters'][0]['image']['id'] === 'MEDIA-TPL'
                && count($params) === 5
                && $params[0]['text'] === 'Chiamaka Balogun'
                && $params[1]['text'] === 'Gala Night'
                && $params[2]['text'] === '6'
                && $params[3]['text'] === $guest->ticket_number
                && str_contains($params[4]['text'], '/i/'.$guest->qr_token);
        });

        Http::assertNotSent(fn (Request $request): bool => in_array($request['type'] ?? null, ['image', 'text'], true));
    }

    public function test_a_template_without_an_image_header_skips_rasterising_the_card(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $this->templateSettings(['whatsapp.template_header_image' => 'no']);

        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldNotReceive('cardPng');
        $this->app->instance(EcardRendererService::class, $renderer);

        Http::fake([
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.TPL']]], 200),
        ]);

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'whatsapp');

        $this->assertTrue($result['sent']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['type'] === 'template'
            && ! isset($request['template']['components'][0]['parameters'][0]['image']));
    }

    public function test_template_failures_are_stored_with_a_friendly_message(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $this->templateSettings();

        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldReceive('cardPng')->once()->andReturn($this->tinyPng());
        $this->app->instance(EcardRendererService::class, $renderer);

        Http::fake([
            'graph.facebook.com/*/media' => Http::response(['id' => 'MEDIA-TPL'], 200),
            'graph.facebook.com/*/messages' => Http::response([
                'error' => ['message' => 'Template not found', 'code' => 132001, 'type' => 'OAuthException'],
            ], 400),
        ]);

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'whatsapp');

        $this->assertFalse($result['sent']);
        $this->assertStringContainsString('template name or language is not approved', (string) $result['error']);
    }

    private function templateSettings(array $overrides = []): void
    {
        app(PlatformSettings::class)->update(array_merge([
            'messaging.driver' => 'live',
            'whatsapp.phone_number_id' => '1196413973562290',
            'whatsapp.token' => 'test-token',
            'sms.country_code' => '255',
            'whatsapp.template_name' => 'fahari_invitation',
            'whatsapp.template_language' => 'en_US',
            'whatsapp.template_header_image' => 'yes',
        ], $overrides));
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
