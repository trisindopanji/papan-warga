<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

final class ReleaseCheck
{
    public const API = 'https://api.github.com/repos/trisindopanji/papan-warga/releases';

    public const PAGE = 'https://github.com/trisindopanji/papan-warga/releases';

    public static function check(bool $preview = false): array
    {
        try {
            $response = Http::accept('application/vnd.github+json')->withHeaders(['User-Agent' => 'Papan-Warga-Release-Check', 'X-GitHub-Api-Version' => '2026-03-10'])->connectTimeout(3)->timeout(6)->withoutRedirecting()->get(self::API, ['per_page' => 30]);
            if (! $response->successful()) {
                return ['status' => 'unavailable', 'version' => null, 'url' => null];
            }
            $rows = $response->json();
            if (! is_array($rows) || ! array_is_list($rows)) {
                return ['status' => 'unavailable', 'version' => null, 'url' => null];
            }
            $latest = null;
            $tag = null;
            foreach ($rows as $r) {
                if (! is_array($r) || ($r['draft'] ?? null) !== false || ! is_bool($r['prerelease'] ?? null) || ! is_string($r['tag_name'] ?? null) || ! is_string($r['published_at'] ?? null)) {
                    continue;
                }
                $candidate = $r['tag_name'];
                if (! preg_match('/^v(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})\.(0|[1-9]\d{0,5})(?:-(alpha|beta|rc)(?:\.(0|[1-9]\d{0,5}))?)?$/D', $candidate)) {
                    continue;
                }
                if (! $preview && ($r['prerelease'] || str_contains($candidate, '-'))) {
                    continue;
                }
                $v = substr($candidate, 1);
                if ($latest === null || version_compare($v, $latest, '>')) {
                    $latest = $v;
                    $tag = $candidate;
                }
            }
            if ($latest === null) {
                return ['status' => 'none', 'version' => null, 'url' => null];
            }

            return ['status' => version_compare($latest, (string) config('papan-warga.version'), '>') ? 'available' : 'current', 'version' => $latest, 'url' => self::PAGE.'/tag/'.rawurlencode($tag)];
        } catch (\Throwable) {
            return ['status' => 'unavailable', 'version' => null, 'url' => null];
        }
    }
}
