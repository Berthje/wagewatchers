<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\WrappedSeason;
use GdImage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** External services can retain these images indefinitely. Never render stats or a selected scope. */
final class EditionCardController
{
    private const array CAPTION = [
        'en' => 'The year in pay across Europe',
        'nl' => 'Een jaar Europese lonen in beeld',
        'fr' => 'Une année de salaires en Europe',
        'de' => 'Europas Gehälter im Jahresrückblick',
    ];

    public function __invoke(Request $request, WrappedSeason $season, string $locale, int $year): Response
    {
        abort_if($request->query(), 400);

        $ttl = $season->expiresAt ? min(3600, $season->expiresAt->timestamp - now()->timestamp) : 3600;
        $image = Cache::remember("card:v3:$locale:$year", $ttl, fn () => base64_encode($this->render($locale, $year)));

        return response(base64_decode($image), 200, ['Content-Type' => 'image/png']);
    }

    private function render(string $locale, int $year): string
    {
        $card = imagecreatefromwebp(resource_path('brand/cover.webp'));
        $logo = imagecreatefromwebp(public_path('prism.webp'));
        $bold = resource_path('brand/Prism-Bold.ttf');
        $regular = resource_path('brand/Prism-Regular.ttf');
        imagecopyresampled($card, $logo, 66, 64, 0, 0, 73, 54, imagesx($logo), imagesy($logo));
        imagettftext($card, 23, 0, 148, 103, 0x191936, $bold, 'WageWatchers');
        imagettftext($card, 78, 0, 66, 282, 0x191936, $bold, 'Wrapped');
        $this->year($card, $bold, (string) $year);
        imagettftext($card, 20, 0, 73, 551, 0x424367, $regular, self::CAPTION[$locale]);

        ob_start();
        try {
            imagepng($card, null, 5);

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function year(GdImage $card, string $font, string $year): void
    {
        $mask = imagecreatetruecolor(554, 178);
        imagettftext($mask, 135, 0, 0, 151, 0xFFFFFF, $font, $year);
        $width = imagettfbbox(135, 0, $font, $year)[2];
        for ($x = 0; $x < imagesx($mask); $x++) {
            $u = min(1, $x / $width);
            $color = ((int) (99 - 94 * $u) << 16) | ((int) (67 + 103 * $u) << 8) | (int) (231 - 82 * $u);
            for ($y = 0; $y < imagesy($mask); $y++) {
                $opacity = imagecolorat($mask, $x, $y) & 255;
                if ($opacity) {
                    imagesetpixel($card, $x + 61, $y + 320, $color | ((127 - ($opacity >> 1)) << 24));
                }
            }
        }
    }
}
