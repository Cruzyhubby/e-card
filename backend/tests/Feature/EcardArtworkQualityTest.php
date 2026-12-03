<?php

namespace Tests\Feature;

use App\Models\DesignVersion;
use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use App\Services\EcardRendererService;
use App\Services\MessagingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EcardArtworkQualityTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_uploaded_raster_renders_at_its_native_resolution(): void
    {
        $event = $this->event($this->organizer());
        $guest = $this->guest($event);
        $this->approveArtwork($event, 'png', $this->png(960, 1360));

        $svg = app(EcardRendererService::class)->render($guest, $event);

        $this->assertStringContainsString('width="960" height="1360"', $svg);
        $this->assertStringContainsString('viewBox="0 0 960 1360"', $svg);
        $this->assertStringContainsString('preserveAspectRatio="none"', $svg);
        $this->assertStringNotContainsString('xMidYMid slice', $svg);
        // 960×1360 is exactly 2× the 480×680 design grid, so the overlay is centred and doubled.
        $this->assertStringContainsString('translate(0 0) scale(2)', $svg);
        $this->assertStringContainsString('Chiamaka Balogun', $svg);
        $this->assertStringContainsString('<svg', $svg);
    }

    public function test_an_uploaded_svg_keeps_its_own_canvas_size(): void
    {
        $event = $this->event($this->organizer());
        $guest = $this->guest($event);

        $svgSource = '<svg xmlns="http://www.w3.org/2000/svg" width="1000" height="1400" viewBox="0 0 1000 1400">'
            .'<rect width="1000" height="1400" fill="#152B22"/></svg>';
        $this->approveArtwork($event, 'svg', $svgSource);

        $rendered = app(EcardRendererService::class)->render($guest, $event);

        $this->assertStringContainsString('width="1000" height="1400"', $rendered);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $rendered);
    }

    public function test_a_low_resolution_upload_is_rejected(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        Sanctum::actingAs($organizer);

        $this->postJson("/api/events/{$event->id}/designs/upload", [
            'file' => UploadedFile::fake()->image('card.png', 480, 680),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_a_high_resolution_upload_is_accepted(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        Sanctum::actingAs($organizer);

        $this->postJson("/api/events/{$event->id}/designs/upload", [
            'file' => UploadedFile::fake()->image('card.png', 1080, 1530),
        ])
            ->assertCreated();
    }

    public function test_an_uploaded_design_goes_live_immediately_and_invitations_send(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        $guest = $this->guest($event);
        Sanctum::actingAs($organizer);

        $this->postJson("/api/events/{$event->id}/designs/upload", [
            'file' => UploadedFile::fake()->image('card.png', 1080, 1530),
        ])
            ->assertCreated()
            ->assertJsonPath('design.status', 'active');

        $this->assertSame('approved', $event->refresh()->currentDesign()->status);

        $result = app(MessagingService::class)->sendToGuest($event, $guest, 'email');
        $this->assertTrue($result['sent']);

        $svg = app(EcardRendererService::class)->render($guest->refresh(), $event->refresh());
        $this->assertStringContainsString('width="1080" height="1530"', $svg);
    }

    public function test_a_newer_upload_supersedes_the_previous_version(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        Sanctum::actingAs($organizer);

        $this->postJson("/api/events/{$event->id}/designs/upload", [
            'file' => UploadedFile::fake()->image('first.png', 1080, 1530),
        ])->assertCreated();

        $this->postJson("/api/events/{$event->id}/designs/upload", [
            'file' => UploadedFile::fake()->image('second.png', 1080, 1530),
        ])->assertCreated();

        $versions = $event->designVersions()->orderBy('version')->get();

        $this->assertSame('superseded', $versions[0]->status);
        $this->assertSame('approved', $versions[1]->status);
        $this->assertSame('second.png', $event->refresh()->currentDesign()->original_name);
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 21, 43, 34));
        ob_start();
        imagepng($image);
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return $binary;
    }

    private function approveArtwork(Event $event, string $format, string $binary): DesignVersion
    {
        return DesignVersion::query()->create([
            'event_id' => $event->id,
            'version' => 1,
            'kind' => 'working',
            'format' => $format,
            'status' => 'approved',
            'file_data' => base64_encode($binary),
            'original_name' => 'card.'.$format,
            'config' => EcardRendererService::defaultConfig(),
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

    private function event(User $organizer): Event
    {
        return Event::create([
            'user_id' => $organizer->id,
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

    private function guest(Event $event): Guest
    {
        return Guest::create([
            'event_id' => $event->id,
            'name' => 'Chiamaka Balogun',
            'phone' => '+255 700 000 000',
            'table_number' => 6,
            'seat_number' => 1,
            'email' => 'chiamaka@example.com',
            'card_type' => 'double',
            'status' => 'sent',
        ]);
    }
}
