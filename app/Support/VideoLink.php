<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A video that lives on YouTube, Facebook, Instagram, TikTok or Vimeo,
 * shown on the site through the platform's own player.
 *
 * The file never touches our host: a long or heavy video goes up to the
 * platform, and only its link is kept here.
 */
final class VideoLink
{
    public const PROVIDERS = [
        'youtube' => 'YouTube',
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'vimeo' => 'Vimeo',
    ];

    private function __construct(
        public readonly string $provider,
        public readonly string $url,
        public readonly string $embed,
        /** Vertical (9:16) players: Reels, TikTok, Shorts. */
        public readonly bool $vertical,
        public readonly ?string $thumbnail = null,
    ) {}

    public function label(): string
    {
        return self::PROVIDERS[$this->provider];
    }

    /** Null for anything that is not a link to a single video we can embed. */
    public static function parse(?string $url): ?self
    {
        $url = trim((string) $url);
        if ($url === '' || ! preg_match('#^https?://#i', $url)) {
            return null;
        }

        $parts = parse_url($url);
        $host = strtolower(preg_replace('/^(www\.|m\.|mobile\.|web\.)/i', '', $parts['host'] ?? ''));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        // YouTube: watch?v=, youtu.be/, /shorts/, /live/, /embed/
        if (in_array($host, ['youtube.com', 'youtu.be', 'youtube-nocookie.com', 'music.youtube.com'], true)) {
            $id = null;
            $vertical = false;
            if ($host === 'youtu.be') {
                $id = trim($path, '/');
            } elseif (isset($query['v'])) {
                $id = (string) $query['v'];
            } elseif (preg_match('#^/(shorts|live|embed)/([^/?]+)#', $path, $m)) {
                $id = $m[2];
                $vertical = $m[1] === 'shorts';
            }

            if ($id && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) {
                return new self(
                    'youtube', $url,
                    // The no-cookie host sets nothing until the visitor presses play.
                    "https://www.youtube-nocookie.com/embed/{$id}?rel=0&autoplay=1",
                    $vertical,
                    "https://i.ytimg.com/vi/{$id}/hqdefault.jpg",
                );
            }

            return null;
        }

        // Instagram: /p/CODE, /reel/CODE, /reels/CODE, /tv/CODE
        if ($host === 'instagram.com' && preg_match('#^/(?:[^/]+/)?(p|reels?|tv)/([A-Za-z0-9_-]+)#', $path, $m)) {
            $kind = $m[1] === 'reels' ? 'reel' : $m[1];

            return new self('instagram', $url, "https://www.instagram.com/{$kind}/{$m[2]}/embed", true);
        }

        // TikTok: /@user/video/ID. Short vm./vt. links need resolving, which
        // would mean calling TikTok from the panel: the full link is asked for.
        if ($host === 'tiktok.com' && preg_match('#/video/(\d+)#', $path, $m)) {
            return new self('tiktok', $url, "https://www.tiktok.com/player/v1/{$m[1]}?autoplay=1&rel=0", true);
        }

        // Facebook: /watch?v=, /reel/ID, /videos/ID, /share/v/, fb.watch/
        if (in_array($host, ['facebook.com', 'fb.watch', 'fb.com'], true)) {
            $isVideo = $host === 'fb.watch'
                || isset($query['v'])
                || preg_match('#/(videos|reel|watch|share/v|share/r)/#', $path.'/');

            if ($isVideo) {
                $vertical = (bool) preg_match('#/(reel|share/r)/#', $path.'/');

                return new self(
                    'facebook', $url,
                    'https://www.facebook.com/plugins/video.php?'.http_build_query([
                        'href' => $url, 'show_text' => 'false', 'autoplay' => 'true',
                    ]),
                    $vertical,
                );
            }

            return null;
        }

        // Vimeo: /123456 or /123456/hash (unlisted)
        if ($host === 'vimeo.com' && preg_match('#^/(\d+)(?:/([a-f0-9]+))?#', $path, $m)) {
            $hash = isset($m[2]) ? "&h={$m[2]}" : '';

            return new self('vimeo', $url, "https://player.vimeo.com/video/{$m[1]}?dnt=1&autoplay=1{$hash}", false);
        }

        return null;
    }
}
