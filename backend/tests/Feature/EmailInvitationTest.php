<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use App\Services\EcardRendererService;
use App\Services\MessagingService;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class EmailInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_email_invitation_is_sent_with_the_png_card_when_smtp_is_configured(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $this->liveEmailSettings();

        $png = $this->tinyPng();
        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldReceive('cardPng')->once()->andReturn($png);
        $this->app->instance(EcardRendererService::class, $renderer);

        Mail::fake();

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'email');

        $this->assertTrue($result['sent']);
        $this->assertSame('sent', $guest->refresh()->status);

        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use ($png) {
            return $mail->hasTo('guest@example.com')
                && $mail->ecardPng === $png
                && $mail->ecardSvg === null
                && str_contains($mail->invitationMessage, 'Chiamaka Balogun');
        });
    }

    public function test_a_failed_png_render_falls_back_to_the_inline_svg(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);
        $this->liveEmailSettings();

        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldReceive('cardPng')->once()->andThrow(new RuntimeException('no rsvg'));
        $renderer->shouldReceive('render')->once()->andReturn('<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->app->instance(EcardRendererService::class, $renderer);

        Mail::fake();

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'email');

        $this->assertTrue($result['sent']);
        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) {
            return $mail->ecardPng === null
                && str_contains((string) $mail->ecardSvg, '<svg');
        });
    }

    public function test_the_email_body_embeds_the_card_as_a_cid_image(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);

        $html = (new InvitationMail($event, $guest, 'Join us for a gala.', $this->tinyPng()))->render();

        // Laravel's renderer inlines embedded parts as data URIs for preview;
        // during real sending the same part becomes a cid: attachment.
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('Gala Night invitation card for Chiamaka Balogun', $html);
        $this->assertStringNotContainsString('<svg', $html);
    }

    public function test_the_log_driver_never_sends_email(): void
    {
        $event = $this->event();
        $guest = $this->guest($event);

        $renderer = Mockery::mock(EcardRendererService::class);
        $renderer->shouldNotReceive('cardPng');
        $this->app->instance(EcardRendererService::class, $renderer);

        Mail::fake();

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'email');

        $this->assertTrue($result['sent']);
        Mail::assertNothingSent();
    }

    private function liveEmailSettings(): void
    {
        app(PlatformSettings::class)->update([
            'messaging.driver' => 'live',
            'mail.host' => 'smtp.gmail.com',
            'mail.port' => 587,
            'mail.username' => 'marwawilliam714@gmail.com',
            'mail.password' => 'app-password',
            'mail.encryption' => 'tls',
            'mail.from_address' => 'marwawilliam714@gmail.com',
            'mail.from_name' => 'Fahari Creative',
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
            'email' => 'guest@example.com',
            'table_number' => 6,
            'seat_number' => 1,
            'card_type' => 'double',
            'status' => 'pending',
        ]);
    }
}
