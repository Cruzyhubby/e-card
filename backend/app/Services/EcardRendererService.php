<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Guest;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Color\Alpha;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class EcardRendererService
{
    public const WIDTH = 480;

    public const HEIGHT = 680;

    private const SERIF = "'Instrument Serif', Georgia, 'Times New Roman', serif";

    private const SANS = "'Plus Jakarta Sans', Helvetica, Arial, sans-serif";

    /**
     * Palette defaults per template. Stored event config always wins.
     *
     * @var array<string, array{bg_color: string, accent_color: string, text_color: string}>
     */
    private const TEMPLATE_PALETTES = [
        'noir' => [
            'bg_color' => '#08120E',
            'accent_color' => '#C49A3C',
            'text_color' => '#FDFAF3',
        ],
        'ivory' => [
            'bg_color' => '#FDFAF3',
            'accent_color' => '#A87F2E',
            'text_color' => '#2E2A24',
        ],
        'emerald' => [
            'bg_color' => '#152B22',
            'accent_color' => '#E2C97E',
            'text_color' => '#FDFAF3',
        ],
        'terracotta' => [
            'bg_color' => '#2B1210',
            'accent_color' => '#D08A6A',
            'text_color' => '#FDFAF3',
        ],
        'royal' => [
            'bg_color' => '#1E3D2F',
            'accent_color' => '#E2C97E',
            'text_color' => '#FDFAF3',
        ],
    ];

    /**
     * @return array{template: string, bg_color: string, accent_color: string, text_color: string, name_color: string, name_x: int, name_y: int, qr_x: int, qr_y: int, qr_size: int, card_type_position: string}
     */
    public static function defaultConfig(?string $accentColor = null): array
    {
        return [
            'template' => 'noir',
            'bg_color' => self::TEMPLATE_PALETTES['noir']['bg_color'],
            'accent_color' => self::sanitizeHex($accentColor) ?? self::TEMPLATE_PALETTES['noir']['accent_color'],
            'text_color' => self::TEMPLATE_PALETTES['noir']['text_color'],
            'name_color' => self::TEMPLATE_PALETTES['noir']['text_color'],
            'name_x' => 50,
            'name_y' => 58,
            'qr_x' => 50,
            'qr_y' => 82,
            'qr_size' => 132,
            'card_type_position' => 'above',
        ];
    }

    /**
     * Resolve a safe, complete e-card configuration for an event.
     *
     * @return array{template: string, bg_color: string, accent_color: string, text_color: string, name_color: string, name_x: int, name_y: int, qr_x: int, qr_y: int, qr_size: int, card_type_position: string}
     */
    public function configFor(Event $event): array
    {
        $config = is_array($event->ecard_config) ? $event->ecard_config : [];

        $template = is_string($config['template'] ?? null) && array_key_exists($config['template'], self::TEMPLATE_PALETTES)
            ? $config['template']
            : 'noir';

        $palette = self::TEMPLATE_PALETTES[$template];
        $textColor = self::sanitizeHex($config['text_color'] ?? null) ?? $palette['text_color'];

        $cardTypePosition = in_array($config['card_type_position'] ?? null, config('eclat.ecard.card_type_positions'), true)
            ? (string) $config['card_type_position']
            : 'above';

        $qrSize = max(88, min(180, (int) ($config['qr_size'] ?? 132)));

        // Older configs stored a bottom preset; translate it to centred
        // coordinates so the free X/Y positioning renders the same spot.
        if (is_numeric($config['qr_x'] ?? null)) {
            $qrX = (float) $config['qr_x'];
        } else {
            $legacyPosition = in_array($config['qr_position'] ?? null, config('eclat.ecard.qr_positions'), true)
                ? (string) $config['qr_position']
                : 'bottom-center';

            $qrX = match ($legacyPosition) {
                'bottom-left' => (self::WIDTH * 0.07) + ($qrSize / 2),
                'bottom-right' => (self::WIDTH * 0.93) - ($qrSize / 2),
                default => self::WIDTH / 2,
            } / self::WIDTH * 100;
        }

        $qrY = is_numeric($config['qr_y'] ?? null)
            ? (float) $config['qr_y']
            : ((self::HEIGHT * 0.945) - 17.04 - ($qrSize / 2)) / self::HEIGHT * 100;

        return [
            'template' => $template,
            'bg_color' => self::sanitizeHex($config['bg_color'] ?? null) ?? $palette['bg_color'],
            'accent_color' => self::sanitizeHex($config['accent_color'] ?? null)
                ?? self::sanitizeHex($event->accent_color)
                ?? $palette['accent_color'],
            'text_color' => $textColor,
            'name_color' => self::sanitizeHex($config['name_color'] ?? null) ?? $textColor,
            'name_x' => max(10, min(90, (int) round($config['name_x'] ?? 50))),
            'name_y' => max(20, min(80, (int) ($config['name_y'] ?? 58))),
            'qr_x' => max(10, min(90, (int) round($qrX))),
            'qr_y' => max(20, min(92, (int) round($qrY))),
            'qr_size' => $qrSize,
            'card_type_position' => $cardTypePosition,
        ];
    }

    /**
     * Rasterise any payload (e.g. an e-card download URL) into a scannable PNG.
     */
    public function qrPng(string $content, int $size = 720): string
    {
        return (new Writer(new GDLibRenderer($size, 4)))
            ->writeString($content, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::M());
    }

    /**
     * WhatsApp can only attach a raster image, so the card SVG the browser and
     * e-mail use is converted with librsvg. The runtime image installs
     * rsvg-convert plus the two card fonts so the PNG matches the design.
     */
    public function cardPng(Guest $guest, Event $event, int $width = 1080): string
    {
        $binary = (string) config('eclat.ecard.rsvg_binary', '/usr/bin/rsvg-convert');

        if (! is_file($binary) || ! is_executable($binary)) {
            throw new RuntimeException('E-card PNG conversion is not available on this host.');
        }

        $process = new Process(
            [$binary, '--format', 'png', '--width', (string) $width],
            null,
            null,
            $this->render($guest, $event),
            30
        );
        $process->run();

        $png = $process->getOutput();

        if (! $process->isSuccessful() || $png === '' || ! str_starts_with($png, "\x89PNG")) {
            Log::warning('E-card PNG conversion failed.', [
                'guest_id' => $guest->id,
                'event_id' => $event->id,
                'exit_code' => $process->getExitCode(),
            ]);

            throw new RuntimeException('E-card PNG conversion failed.');
        }

        return $png;
    }

    /**
     * Render the card exactly as the organizer designed it in the studio
     * (admin/src/components/ui/EcardPreview.jsx), expressed on the 480×680 canvas.
     */
    public function render(Guest $guest, Event $event, ?string $nonce = null): string
    {
        $config = $this->configFor($event);
        $accent = $config['accent_color'];
        $textColor = $config['text_color'];

        $artwork = $event->currentDesign();

        if ($artwork !== null && $artwork->file_data !== null) {
            return $this->renderArtwork($guest, $config, $artwork->file_data, $artwork->format, $nonce);
        }

        $monogram = $this->initials($event->host_name);

        $svg = [];
        $svg[] = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img" aria-label="%s">',
            self::WIDTH,
            self::HEIGHT,
            self::WIDTH,
            self::HEIGHT,
            $this->escape($event->title.' invitation')
        );
        $svg[] = $this->background($accent, $nonce);
        $svg[] = sprintf('<rect width="%d" height="%d" fill="%s"/>', self::WIDTH, self::HEIGHT, $config['bg_color']);
        $svg[] = sprintf('<rect width="%d" height="%d" fill="url(#eclat-glow-top)"/>', self::WIDTH, self::HEIGHT);
        $svg[] = sprintf('<rect width="%d" height="%d" fill="url(#eclat-glow-bottom)"/>', self::WIDTH, self::HEIGHT);
        $svg[] = $this->text(513.6, 292, $monogram, $textColor, 211, '400', 'end', 0, 0.045, self::SERIF);
        $svg[] = sprintf(
            '<rect x="16.32" y="23.12" width="447.36" height="633.76" rx="17.6" fill="none" stroke="%s" stroke-opacity="0.26"/>',
            $accent
        );

        $svg[] = sprintf('<circle cx="240" cy="60" r="21.6" fill="none" stroke="%s" stroke-opacity="0.44"/>', $accent);
        $svg[] = $this->text(240, 66.5, $monogram, $accent, 17.28, '400', 'middle', 0, 1.0, self::SERIF);
        $svg[] = $this->text(240, 107, 'YOU ARE INVITED', $accent, 8.64, '600', 'middle', 3.63);

        $titleLines = $this->headline($event->title, 27, 2);
        $titleTop = 121.44;
        foreach ($titleLines as $index => $line) {
            $svg[] = $this->text(
                240,
                $titleTop + ($index * 35.6) + 29.4,
                $line,
                $textColor,
                34.56,
                '400',
                'middle',
                -0.41,
                1.0,
                self::SERIF
            );
        }

        $hostTop = $titleTop + (count($titleLines) * 35.6) + 7.68;
        $svg[] = $this->text(
            240,
            $hostTop + 12.8,
            mb_strtoupper('Hosted by '.$event->host_name),
            $textColor,
            11.04,
            '400',
            'middle',
            2.43,
            0.6
        );

        $dividerY = $hostTop + 36.48;
        $svg[] = sprintf(
            '<line x1="43.2" y1="%s" x2="222.96" y2="%s" stroke="%s" stroke-opacity="0.3"/>',
            $this->num($dividerY),
            $this->num($dividerY),
            $accent
        );
        $svg[] = sprintf(
            '<line x1="257.04" y1="%s" x2="436.8" y2="%s" stroke="%s" stroke-opacity="0.3"/>',
            $this->num($dividerY),
            $this->num($dividerY),
            $accent
        );
        $svg[] = sprintf(
            '<rect x="237.36" y="%s" width="5.28" height="5.28" fill="%s" transform="rotate(45 240 %s)"/>',
            $this->num($dividerY - 2.64),
            $accent,
            $this->num($dividerY)
        );

        $dateLabel = $event->event_date?->format('D, j M Y') ?? '—';
        $timeLabel = $event->start_time_label;
        $dateWidth = 101.0;
        $timeWidth = mb_strlen($timeLabel) >= 8 ? 55.0 : 46.0;
        $columnGap = 33.6;
        $groupStart = 240 - (($dateWidth + $timeWidth + ($columnGap * 2) + 1) / 2);
        $dateX = $groupStart + ($dateWidth / 2);
        $separatorX = $groupStart + $dateWidth + $columnGap + 0.5;
        $timeX = $separatorX + 0.5 + $columnGap + ($timeWidth / 2);

        $metaTop = $dividerY + 17.04;
        $svg[] = $this->text($dateX, $metaTop + 8.96, 'DATE', $textColor, 7.68, '400', 'middle', 2.3, 0.6);
        $svg[] = $this->text($timeX, $metaTop + 8.96, 'TIME', $textColor, 7.68, '400', 'middle', 2.3, 0.6);
        $svg[] = $this->text($dateX, $metaTop + 30.4, $dateLabel, $textColor, 12.48, '600');
        $svg[] = $this->text($timeX, $metaTop + 30.4, $timeLabel, $textColor, 12.48, '600');
        $svg[] = sprintf(
            '<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="%s" stroke-opacity="0.18"/>',
            $this->num($separatorX),
            $this->num($metaTop + 3.36),
            $this->num($separatorX),
            $this->num($metaTop + 34.56),
            $textColor
        );

        $venueTop = $metaTop + 48.48;
        $venueLines = $this->wrap($event->venue ?: 'Venue to be announced', 56, 2);
        foreach ($venueLines as $index => $line) {
            $svg[] = $this->text(
                240,
                $venueTop + 13.9 + ($index * 18.72),
                $line,
                $textColor,
                11.52,
                '400',
                'middle',
                0,
                0.6
            );
        }

        $description = trim((string) $event->description);
        if ($description !== '') {
            $descriptionTop = $venueTop + (count($venueLines) * 18.72) + 8.64;
            foreach ($this->wrap($description, 62, 2) as $index => $line) {
                $svg[] = $this->text(
                    240,
                    $descriptionTop + 11.68 + ($index * 15.6),
                    $line,
                    $textColor,
                    9.6,
                    '400',
                    'middle',
                    0,
                    0.5
                );
            }
        }

        $svg[] = $this->guestBlock($guest, $config, $textColor, $accent);
        $svg[] = $this->qrBlock($guest, $config, $accent, $textColor);

        $svg[] = '</svg>';

        return implode('', $svg);
    }

    /**
     * Uploaded artwork fills the canvas at its own resolution so the upload is
     * never cropped or downsampled; the guest name and live QR are scaled onto
     * it as an overlay layer.
     */
    private function renderArtwork(Guest $guest, array $config, string $fileData, ?string $format, ?string $nonce = null): string
    {
        $mime = DesignService::MIME[$format ?? 'svg'] ?? 'image/png';
        [$width, $height] = $this->artworkSize($fileData, $format);

        // Overlay zones are designed on a 480×680 grid; fit that grid inside the
        // upload so the guest name, card label and QR stay inside the artwork.
        $scale = min($width / self::WIDTH, $height / self::HEIGHT);
        $offsetX = ($width - self::WIDTH * $scale) / 2;
        $offsetY = ($height - self::HEIGHT * $scale) / 2;

        return implode('', [
            sprintf(
                '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img" aria-label="%s">',
                $width,
                $height,
                $width,
                $height,
                $this->escape($guest->name.' invitation')
            ),
            $this->fontStyles($nonce),
            sprintf('<rect width="%d" height="%d" fill="%s"/>', $width, $height, $config['bg_color']),
            sprintf(
                '<image href="data:%s;base64,%s" x="0" y="0" width="%d" height="%d" preserveAspectRatio="none"/>',
                $mime,
                $fileData,
                $width,
                $height
            ),
            sprintf(
                '<g transform="translate(%s %s) scale(%s)">',
                $this->num($offsetX),
                $this->num($offsetY),
                $this->num($scale)
            ),
            $this->guestBlock($guest, $config, $config['text_color'], $config['accent_color'], compact: true),
            $this->qrBlock($guest, $config, $config['accent_color'], $config['text_color'], compact: true),
            '</g>',
            '</svg>',
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function artworkSize(string $fileData, ?string $format): array
    {
        $binary = base64_decode($fileData, true);

        if ($binary === false || $binary === '') {
            return [self::WIDTH, self::HEIGHT];
        }

        if (($format ?? 'svg') === 'svg') {
            return $this->svgSize($binary) ?? [self::WIDTH, self::HEIGHT];
        }

        $info = @getimagesizefromstring($binary);

        if (! is_array($info) || (int) $info[0] < 1 || (int) $info[1] < 1) {
            return [self::WIDTH, self::HEIGHT];
        }

        return [(int) $info[0], (int) $info[1]];
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function svgSize(string $svg): ?array
    {
        if (preg_match('/<svg\b[^>]*>/i', $svg, $matches) !== 1) {
            return null;
        }

        $tag = $matches[0];

        if (preg_match('/\bwidth="([\d.]+)(?:px)?"/i', $tag, $width) === 1
            && preg_match('/\bheight="([\d.]+)(?:px)?"/i', $tag, $height) === 1) {
            return [
                max(1, (int) round((float) $width[1])),
                max(1, (int) round((float) $height[1])),
            ];
        }

        if (preg_match('/viewBox="([^"]+)"/i', $tag, $viewBox) === 1) {
            $parts = preg_split('/[\s,]+/', trim($viewBox[1]));

            if (is_array($parts) && count($parts) === 4) {
                return [
                    max(1, (int) round((float) $parts[2])),
                    max(1, (int) round((float) $parts[3])),
                ];
            }
        }

        return null;
    }

    private function background(string $accent, ?string $nonce = null): string
    {
        return $this->fontStyles($nonce)
            .'<defs>'
            .'<radialGradient id="eclat-glow-top" gradientUnits="userSpaceOnUse" cx="0" cy="0" r="1"'
            .' gradientTransform="translate(422.4 -27.2) scale(336 353.6)">'
            .sprintf('<stop offset="0" stop-color="%s" stop-opacity="0.2"/>', $accent)
            .sprintf('<stop offset="0.62" stop-color="%s" stop-opacity="0"/>', $accent)
            .'</radialGradient>'
            .'<radialGradient id="eclat-glow-bottom" gradientUnits="userSpaceOnUse" cx="0" cy="0" r="1"'
            .' gradientTransform="translate(19.2 707.2) scale(278.4 312.8)">'
            .sprintf('<stop offset="0" stop-color="%s" stop-opacity="0.133"/>', $accent)
            .sprintf('<stop offset="0.6" stop-color="%s" stop-opacity="0"/>', $accent)
            .'</radialGradient>'
            .'</defs>';
    }

    /**
     * Embed the studio's webfonts so a downloaded SVG keeps the designed typography
     * even when it is opened offline or embedded as an image.
     */
    private function fontStyles(?string $nonce = null): string
    {
        static $faces = null;

        if ($faces === null) {
            $faces = '';

            foreach ([
                "'Instrument Serif'" => ['instrument-serif-latin.woff2', '400'],
                "'Plus Jakarta Sans'" => ['plus-jakarta-sans-latin.woff2', '400 800'],
            ] as $family => [$file, $weight]) {
                $path = resource_path('fonts/'.$file);

                if (! is_file($path)) {
                    continue;
                }

                $faces .= sprintf(
                    "@font-face{font-family:%s;font-style:normal;font-weight:%s;src:url(data:font/woff2;base64,%s) format('woff2');}",
                    $family,
                    $weight,
                    base64_encode((string) file_get_contents($path))
                );
            }
        }

        if ($faces === '') {
            return '';
        }

        // Embedded in a page, the style element needs this response's nonce.
        $attr = $nonce === null ? '' : ' nonce="'.$this->escape($nonce).'"';

        return '<style'.$attr.'>'.$faces.'</style>';
    }

    /**
     * Imported artwork carries only the guest name; the studio design also
     * shows the accent underline and seating.
     */
    private function guestBlock(Guest $guest, array $config, string $textColor, string $accent, bool $compact = false): string
    {
        $lines = $this->headline($guest->name, 34, 2);
        $lineHeight = 28.0;
        $hasTable = ! $compact && $guest->table_number !== null;
        $nameHeight = count($lines) * $lineHeight;
        $blockHeight = $nameHeight + 7.24 + ($hasTable ? 19.92 : 0);
        $centerX = self::WIDTH * $config['name_x'] / 100;
        $top = (self::HEIGHT * $config['name_y'] / 100) - ($blockHeight / 2);
        $nameColor = $config['name_color'] ?? $textColor;

        $html = [];
        foreach ($lines as $index => $line) {
            $html[] = $this->text(
                $centerX,
                $top + ($index * $lineHeight) + 23,
                $line,
                $nameColor,
                25.92,
                '400',
                'middle',
                0,
                1.0,
                self::SERIF
            );
        }

        if ($compact) {
            return implode('', $html);
        }

        $underlineY = $top + $nameHeight + 6.24;
        $html[] = sprintf(
            '<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="%s"/>',
            $this->num($centerX - 21.6),
            $this->num($underlineY),
            $this->num($centerX + 21.6),
            $this->num($underlineY),
            $accent
        );

        if ($hasTable) {
            $label = 'TABLE '.$guest->table_number
                .($guest->seat_number !== null ? ' · SEAT '.$guest->seat_number : '');
            $html[] = $this->text($centerX, $underlineY + 17.6, $label, $accent, 9.12, '600', 'middle', 2.74);
        }

        return implode('', $html);
    }

    /**
     * The guest name, card-type label and QR are the live overlay on imported
     * artwork; the studio design additionally shows the white frame and the
     * gate caption.
     */
    private function qrBlock(Guest $guest, array $config, string $accent, string $textColor, bool $compact = false): string
    {
        $widthPercent = max(16.0, min(34.0, $config['qr_size'] / self::WIDTH * 100));
        $boxWidth = $widthPercent / 100 * self::WIDTH;
        $padding = 7.2;
        // The studio's white frame is square: width includes the 1.5cqw padding (border-box).
        $boxHeight = $boxWidth;
        $labelGap = 6.24;

        $boxX = (self::WIDTH * $config['qr_x'] / 100) - ($boxWidth / 2);
        $boxY = (self::HEIGHT * $config['qr_y'] / 100) - ($boxHeight / 2);
        $qrSize = (int) round($compact ? $boxWidth : $boxWidth - ($padding * 2));

        $html = [];
        if ($config['card_type_position'] !== 'hidden') {
            $html[] = $this->text(
                $boxX + ($boxWidth / 2),
                $config['card_type_position'] === 'below'
                    ? $boxY + $boxHeight + 26.4
                    : $boxY - 6.72,
                mb_strtoupper($this->cardTypeLabel($guest)),
                $accent,
                7.68,
                '600',
                'middle',
                2.11,
                0.9
            );
        }
        if (! $compact) {
            $html[] = '<defs><filter id="eclat-qr-shadow" x="-40%" y="-40%" width="180%" height="180%">'
                .'<feDropShadow dx="0" dy="12" stdDeviation="10" flood-color="#000000" flood-opacity="0.45"/>'
                .'</filter></defs>';
            $html[] = sprintf(
                '<rect x="%s" y="%s" width="%s" height="%s" rx="5.28" fill="#FFFFFF" filter="url(#eclat-qr-shadow)"/>',
                $this->num($boxX),
                $this->num($boxY),
                $this->num($boxWidth),
                $this->num($boxHeight)
            );
        }
        $html[] = $this->qrSvg(
            rtrim((string) config('app.url'), '/').'/i/'.$guest->qr_token,
            $qrSize,
            (int) round($compact ? $boxX : $boxX + $padding),
            (int) round($compact ? $boxY : $boxY + $padding),
            $accent,
            $textColor,
            transparentBackground: $compact
        );
        if (! $compact) {
            $html[] = $this->text(
                $boxX + ($boxWidth / 2),
                $boxY + $boxHeight + $labelGap + 7.9,
                'SCAN AT THE GATE',
                $textColor,
                7.2,
                '600',
                'middle',
                1.87,
                0.5
            );
        }

        return implode('', $html);
    }

    private function cardTypeLabel(Guest $guest): string
    {
        $label = match ($guest->card_type) {
            'double' => 'Double',
            'group' => 'Group',
            'vip' => 'VIP',
            default => 'Single',
        };

        return $label.' pass';
    }

    private function qrSvg(string $content, int $size, int $x, int $y, string $accent, string $textColor, bool $transparentBackground = false): string
    {
        try {
            $fill = $transparentBackground
                ? Fill::uniformColor(new Alpha(0, new Rgb(255, 255, 255)), new Rgb(0, 0, 0))
                : Fill::default();
            $renderer = new ImageRenderer(
                new RendererStyle($size, 4, null, null, $fill),
                new SvgImageBackEnd
            );

            $qr = (new Writer($renderer))
                ->writeString($content, Encoder::DEFAULT_BYTE_MODE_ENCODING, ErrorCorrectionLevel::M());
            $qr = preg_replace('/^<\?xml[^>]*\?>\s*/', '', $qr) ?? $qr;
            $qr = preg_replace('/<!DOCTYPE[^>]*>\s*/', '', $qr) ?? $qr;
            $qr = preg_replace('/<svg\b/', sprintf('<svg x="%d" y="%d"', $x, $y), $qr, 1) ?? $qr;

            return $qr;
        } catch (Throwable $exception) {
            Log::warning('E-card QR generation failed.', [
                // Never log the raw token: it is the guest's gate credential.
                'qr_hash' => substr(hash('sha256', $content), 0, 12),
                'error' => $exception->getMessage(),
            ]);

            return $this->qrPlaceholder($x, $y, $size, $accent, $textColor);
        }
    }

    private function qrPlaceholder(int $x, int $y, int $size, string $accent, string $textColor): string
    {
        $inner = $size - 24;

        return '<g fill="none" stroke="'.$textColor.'" stroke-width="2" opacity="0.75">'
            .sprintf('<rect x="%d" y="%d" width="%d" height="%d"/>', $x + 12, $y + 12, $inner, $inner)
            .sprintf('<rect x="%d" y="%d" width="26" height="26" fill="%s"/>', $x + 20, $y + 20, $accent)
            .sprintf('<rect x="%d" y="%d" width="26" height="26" fill="%s"/>', $x + $size - 46, $y + 20, $accent)
            .sprintf('<rect x="%d" y="%d" width="26" height="26" fill="%s"/>', $x + 20, $y + $size - 46, $accent)
            .'</g>'
            .$this->text($x + ($size / 2), $y + ($size / 2) + 4, 'PASS', $textColor, 9, '700', 'middle', 2);
    }

    private function text(
        int|float $x,
        int|float $y,
        string $value,
        string $fill,
        int|float $size,
        string $weight = '400',
        string $anchor = 'middle',
        int|float $letterSpacing = 0,
        float $opacity = 1.0,
        string $family = self::SANS
    ): string {
        return sprintf(
            '<text x="%s" y="%s" fill="%s" fill-opacity="%s" font-size="%s" font-weight="%s" font-family="%s" text-anchor="%s"%s>%s</text>',
            $this->num($x),
            $this->num($y),
            $fill,
            $this->num($opacity),
            $this->num($size),
            $weight,
            $family,
            $anchor,
            abs($letterSpacing) > 0.0001 ? ' letter-spacing="'.$this->num($letterSpacing).'"' : '',
            $this->escape($value)
        );
    }

    /**
     * Mirror CSS text-balance for short headings: prefer the two-line split whose
     * halves are closest in length instead of filling the first line greedily.
     *
     * @return list<string>
     */
    private function headline(string $value, int $charactersPerLine, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($value)) ?: [];

        if (count($words) > 1 && mb_strlen(implode(' ', $words)) > $charactersPerLine) {
            $best = null;
            $bestScore = null;

            for ($split = 1; $split < count($words); $split++) {
                $first = implode(' ', array_slice($words, 0, $split));
                $second = implode(' ', array_slice($words, $split));

                if (mb_strlen($first) > $charactersPerLine || mb_strlen($second) > $charactersPerLine) {
                    continue;
                }

                $score = abs(mb_strlen($first) - mb_strlen($second));
                if ($bestScore === null || $score < $bestScore) {
                    $bestScore = $score;
                    $best = [$first, $second];
                }
            }

            if ($best !== null) {
                return $best;
            }
        }

        return $this->wrap($value, $charactersPerLine, $maxLines);
    }

    /**
     * @return array<int, string>
     */
    private function wrap(string $value, int $charactersPerLine, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($value)) ?: [];
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;

            if (mb_strlen($candidate) <= $charactersPerLine) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
            }

            $current = $word;
        }

        if ($current !== '') {
            $lines[] = $current;
        }

        if ($lines === []) {
            return [''];
        }

        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $lastIndex = $maxLines - 1;
            $lines[$lastIndex] = rtrim(mb_substr($lines[$lastIndex], 0, max(1, $charactersPerLine - 1))).'…';
        }

        return $lines;
    }

    private function initials(string $name): string
    {
        $parts = array_values(array_filter(preg_split('/\s+/u', trim($name)) ?: [], static fn (string $part): bool => $part !== ''));

        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= mb_substr($part, 0, 1);
        }

        return $letters === '' ? 'G' : mb_strtoupper($letters);
    }

    private static function sanitizeHex(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? strtoupper($value) : null;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function num(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
