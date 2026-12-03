<?php

namespace App\Services;

use App\Models\DesignApproval;
use App\Models\DesignVersion;
use App\Models\Event;
use App\Models\SharedTemplate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class DesignService
{
    public const MIME = [
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];

    public static function formatOf(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    public static function encode(UploadedFile $file): string
    {
        return base64_encode((string) file_get_contents($file->getRealPath()));
    }

    /**
     * Uploaded SVGs are served inline, so reject active content.
     */
    public static function assertSafe(UploadedFile $file): void
    {
        if (self::formatOf($file) !== 'svg') {
            return;
        }

        SvgSanitizer::assertSafe((string) file_get_contents($file->getRealPath()));
    }

    /**
     * Raster uploads are embedded at native resolution, so a small file would
     * print a blurry e-card. SVGs scale as vectors and skip this check.
     */
    public static function assertResolution(UploadedFile $file): void
    {
        if (self::formatOf($file) === 'svg') {
            return;
        }

        $info = @getimagesize($file->getRealPath());

        if (! is_array($info)) {
            return;
        }

        if ((int) $info[0] < 960 || (int) $info[1] < 1200) {
            throw ValidationException::withMessages([
                'file' => ['Upload the e-card at 960×1200 px or larger so the printed design stays sharp.'],
            ]);
        }
    }

    public function createFromTemplate(Event $event, User $user, SharedTemplate $template, ?array $config = null): DesignVersion
    {
        return $this->createVersion($event, $user, [
            'template_id' => $template->id,
            'format' => $template->format,
            'file_data' => $template->file_data,
            'original_name' => $template->original_name,
            'config' => $config ?? $this->configFor($event),
        ]);
    }

    public function createFromUpload(Event $event, User $user, UploadedFile $file, ?array $config = null): DesignVersion
    {
        return $this->createVersion($event, $user, [
            'template_id' => null,
            'format' => self::formatOf($file),
            'file_data' => self::encode($file),
            'original_name' => $file->getClientOriginalName(),
            'config' => $config ?? $this->configFor($event),
        ]);
    }

    /**
     * Every new design goes live immediately: older artwork is superseded so the
     * renderer always uses the newest version.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createVersion(Event $event, User $user, array $attributes): DesignVersion
    {
        return DB::transaction(function () use ($event, $user, $attributes): DesignVersion {
            $version = ((int) $event->designVersions()->max('version')) + 1;

            DesignVersion::query()
                ->where('event_id', $event->id)
                ->where('status', 'approved')
                ->update(['status' => 'superseded']);

            $design = DesignVersion::query()->create([
                'event_id' => $event->id,
                'template_id' => $attributes['template_id'],
                'version' => $version,
                'kind' => 'working',
                'format' => $attributes['format'],
                'status' => 'approved',
                'file_data' => $attributes['file_data'],
                'original_name' => $attributes['original_name'],
                'config' => $attributes['config'],
                'created_by' => $user->id,
            ]);

            $config = is_array($design->config) ? $design->config : [];

            if ($config !== []) {
                $event->update(['ecard_config' => $config]);
            }

            $this->log($design, 'activated', $user->name, null, $user->id);

            return $design;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(DesignVersion $design): array
    {
        $design->loadMissing(['template:id,name', 'creator:id,name']);

        return [
            'id' => (int) $design->id,
            'version' => (int) $design->version,
            'status' => $design->status === 'approved' ? 'active' : $design->status,
            'format' => $design->format,
            'original_name' => $design->original_name,
            'template' => $design->template?->name,
            'config' => $design->config,
            'file_url' => $design->file_data !== null
                ? URL::temporarySignedRoute('design-files.show', now()->addHours(12), ['design' => $design->id])
                : null,
            'created_by' => $design->creator?->name,
            'created_at' => $design->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(Event $event): array
    {
        $versions = $event->designVersions()
            ->with(['template:id,name', 'creator:id,name'])
            ->orderByDesc('version')
            ->get();

        return [
            'event' => [
                'id' => (int) $event->id,
                'title' => $event->title,
                'host_name' => $event->host_name,
                'event_date' => $event->event_date?->format('Y-m-d'),
                'start_time' => (string) $event->start_time,
                'venue' => $event->venue,
                'accent_color' => $event->accent_color,
                'ecard_config' => $event->ecard_config,
            ],
            'has_workflow' => $versions->isNotEmpty(),
            'latest' => $versions->isNotEmpty() ? $this->payload($versions->first()) : null,
            'versions' => $versions
                ->map(fn (DesignVersion $design): array => $this->payload($design))
                ->values()
                ->all(),
        ];
    }

    private function log(DesignVersion $design, string $action, ?string $actorName, ?string $comment, ?int $actorId): void
    {
        DesignApproval::query()->create([
            'design_version_id' => $design->id,
            'action' => $action,
            'actor_name' => $actorName,
            'actor_id' => $actorId,
            'comment' => $comment,
            'acted_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function configFor(Event $event): array
    {
        return is_array($event->ecard_config) ? $event->ecard_config : [];
    }
}
