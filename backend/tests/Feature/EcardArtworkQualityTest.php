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
        // Imported artwork carries the guest name, the card-type label and the QR block.
        $this->assertStringContainsString('DOUBLE PASS', $svg);
        $this->assertStringNotContainsString('TABLE 6', $svg);
        $this->assertStringNotContainsString('SCAN AT THE GATE', $svg);
        $this->assertStringNotContainsString('<line', $svg);
        // The QR sits directly on the artwork: no white frame or background.
        $this->assertStringNotContainsString('fill="#FFFFFF"', $svg);
        $this->assertStringNotContainsString('fill="#ffffff"', $svg);
    }

    public function test_the_studio_design_keeps_the_full_overlay(): void
    {
        $event = $this->event($this->organizer());
        $guest = $this->guest($event);

        $svg = app(EcardRendererService::class)->render($guest, $event);

        $this->assertStringContainsString('Chiamaka Balogun', $svg);
        $this->assertStringContainsString('TABLE 6 · SEAT 1', $svg);
        $this->assertStringContainsString('DOUBLE PASS', $svg);
        $this->assertStringContainsString('SCAN AT THE GATE', $svg);
        // The studio design keeps the white QR frame for contrast.
        $this->assertStringContainsString('fill="#FFFFFF"', $svg);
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

    public function test_the_guest_name_and_qr_follow_free_xy_positions(): void
    {
        $event = $this->event($this->organizer());
        $guest = $this->guest($event);
        $event->update(['ecard_config' => array_merge(EcardRendererService::defaultConfig(), [
            'name_x' => 30,
            'name_y' => 40,
            'name_color' => '#FF8800',
            'qr_x' => 70,
            'qr_y' => 60,
        ])]);

        $config = app(EcardRendererService::class)->configFor($event->refresh());

        $this->assertSame(30, $config['name_x']);
        $this->assertSame(70, $config['qr_x']);
        $this->assertSame(60, $config['qr_y']);
        $this->assertSame('#FF8800', $config['name_color']);

        $svg = app(EcardRendererService::class)->render($guest, $event->refresh());

        // 30% of 480 for the name; 70% / 60% of the canvas for the 132px QR box.
        $this->assertStringContainsString('<text x="144"', $svg);
        $this->assertStringContainsString('fill="#FF8800"', $svg);
        $this->assertStringContainsString('x="270" y="342"', $svg);
    }

    public function test_legacy_qr_presets_translate_to_centred_coordinates(): void
    {
        $event = $this->event($this->organizer());
        $legacy = EcardRendererService::defaultConfig();
        unset($legacy['qr_x'], $legacy['qr_y']);
        $legacy['qr_position'] = 'bottom-left';
        $event->update(['ecard_config' => $legacy]);

        $config = app(EcardRendererService::class)->configFor($event->refresh());

        $this->assertSame(21, $config['qr_x']);
        $this->assertSame(82, $config['qr_y']);
    }

    public function test_free_positioning_can_be_saved_and_bounds_are_enforced(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        Sanctum::actingAs($organizer);

        $this->putJson("/api/events/{$event->id}", ['ecard_config' => [
            'name_x' => 35,
            'name_color' => '#112233',
            'qr_x' => 65,
            'qr_y' => 70,
        ]])->assertOk();

        $config = $event->refresh()->ecard_config;

        $this->assertSame(35, $config['name_x']);
        $this->assertSame(65, $config['qr_x']);
        $this->assertSame(70, $config['qr_y']);
        $this->assertSame('#112233', $config['name_color']);

        $this->putJson("/api/events/{$event->id}", ['ecard_config' => ['qr_y' => 99]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ecard_config.qr_y');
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
