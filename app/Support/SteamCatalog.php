<?php

namespace App\Support;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Steam mağazasının arama kutusu servisi (IStoreQueryService/SearchSuggestions): oyun adı,
 * görsellerin gerçek adresleri ve Türkçe kısa açıklama tek istekte gelir. Anahtar gerekmez.
 * Steam'e ulaşılamazsa boş sonuç döner; satıcı kendi görselini ve açıklamasını yazar.
 */
class SteamCatalog
{
    private const URL = 'https://api.steampowered.com/IStoreQueryService/SearchSuggestions/v1/';

    /** Demo, film müziği gibi eklentiler önerilmez. */
    private const EXTRA = '/\b(dlc|soundtrack|ost|season pass|bundle|pack|paket|kit|kiti|expansion pass|upgrade|artbook|demo)\b/iu';

    /** Yazılan kelimeye uyan oyunlar (en fazla $limit). Sonuç bir gün saklanır. */
    public static function search(string $term, int $limit = 25): array
    {
        $term = trim($term);

        if (mb_strlen($term) < 2 || mb_strlen($term) > 80) {
            return [];
        }

        $key = 'steam-search:v5:'.$limit.':'.md5(mb_strtolower($term));
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = Http::timeout(6)->acceptJson()->get(self::URL, self::query($term, $limit));
        } catch (Throwable) {
            return [];
        }

        $items = self::parse($response);

        if ($response->successful()) {
            Cache::put($key, $items, now()->addDay());
        }

        return $items;
    }

    /**
     * Liste hâlinde eklemede her ad için en iyi eşleşme; istekler 8'erli paralel gider.
     *
     * @param  array<int, string>  $names
     * @return array<string, array|null>  ad => oyun bilgisi ya da null
     */
    public static function bestMatches(array $names): array
    {
        $found = [];

        foreach (array_chunk(array_values(array_unique($names)), 8) as $chunk) {
            try {
                $responses = Http::pool(fn (Pool $pool) => array_map(
                    fn ($name) => $pool->as($name)->timeout(8)->acceptJson()->get(self::URL, self::query($name, 5)),
                    $chunk,
                ));
            } catch (Throwable) {
                $responses = [];
            }

            foreach ($chunk as $name) {
                $response = $responses[$name] ?? null;
                $found[$name] = $response instanceof Response ? self::pick($name, self::parse($response)) : null;
            }
        }

        return $found;
    }

    /** Aynı adı taşıyan sonucu tercih eder; yoksa Steam'in ilk sonucu. */
    private static function pick(string $name, array $items): ?array
    {
        $wanted = self::fold($name);

        foreach ($items as $item) {
            if (self::fold($item['name']) === $wanted) {
                return $item;
            }
        }

        return $items[0] ?? null;
    }

    private static function query(string $term, int $limit): array
    {
        return ['input_json' => json_encode([
            'search_term' => $term,
            'max_results' => $limit,
            'context' => ['language' => 'turkish', 'country_code' => 'TR'],
            'data_request' => ['include_assets' => true, 'include_basic_info' => true],
            'filters' => ['type_filters' => ['include_games' => true, 'include_software' => true]],
        ], JSON_UNESCAPED_UNICODE)];
    }

    private static function parse(Response $response): array
    {
        if (! $response->successful()) {
            return [];
        }

        $items = Collection::make($response->json('response.store_items') ?? [])
            ->filter(fn ($item) => ($item['success'] ?? 1) === 1 && filled($item['name'] ?? null))
            ->reject(fn ($item) => preg_match(self::EXTRA, (string) $item['name']))
            ->map(function ($item) {
                $assets = $item['assets'] ?? [];
                $url = fn (?string $file) => $file && isset($assets['asset_url_format'])
                    ? 'https://shared.akamai.steamstatic.com/store_item_assets/'.str_replace('${FILENAME}', $file, $assets['asset_url_format'])
                    : null;

                return [
                    'name' => trim(preg_replace('/\s+/u', ' ', str_replace(['™', '®', '©'], '', (string) $item['name']))),
                    'cover' => $url($assets['library_capsule'] ?? null),
                    'wide' => $url($assets['header'] ?? null) ?? $url($assets['main_capsule'] ?? null) ?? $url($assets['small_capsule'] ?? null),
                    'about' => self::about($item['basic_info']['short_description'] ?? ''),
                ];
            })
            ->filter(fn ($item) => $item['cover'] || $item['wide'])
            ->values()->all();

        return self::translateItems($items);
    }

    /** Açıklama Türkçe değilse ücretsiz çeviri servisiyle Türkçeye çevirir ve önbelleğe alır. */
    public static function toTurkish(string $text): string
    {
        $text = trim($text);
        if ($text === '' || self::looksTurkish($text)) {
            return $text;
        }

        $cacheKey = 'tr-about:'.md5($text);
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        try {
            $res = Http::timeout(4)->acceptJson()->get('https://api.mymemory.translated.net/get', [
                'q' => $text,
                'langpair' => 'en|tr',
            ]);
            $translated = $res->successful() ? trim((string) $res->json('responseData.translatedText')) : '';
            if ($translated !== '' && ! str_contains($translated, 'MYMEMORY WARNING')) {
                $translated = Str::limit($translated, 297, '...', preserveWords: true);
                Cache::put($cacheKey, $translated, now()->addDays(30));

                return $translated;
            }
        } catch (Throwable) {
            // Çeviri servisine ulaşılamazsa özgün metin kalır
        }

        return $text;
    }

    private static function translateItems(array $items): array
    {
        $need = [];
        foreach ($items as $i => $item) {
            $about = $item['about'] ?? '';
            if ($about === '' || self::looksTurkish($about)) {
                continue;
            }
            $cacheKey = 'tr-about:'.md5($about);
            if ($cached = Cache::get($cacheKey)) {
                $items[$i]['about'] = $cached;
            } elseif (count($need) < 6) {
                $need[$i] = $about;
            }
        }

        if ($need === []) {
            return $items;
        }

        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn ($text, $idx) => $pool->as((string) $idx)->timeout(4)->acceptJson()->get('https://api.mymemory.translated.net/get', [
                    'q' => $text,
                    'langpair' => 'en|tr',
                ]),
                $need,
                array_keys($need),
            ));

            foreach ($need as $idx => $original) {
                $res = $responses[(string) $idx] ?? null;
                if ($res instanceof Response && $res->successful()) {
                    $translated = trim((string) $res->json('responseData.translatedText'));
                    if ($translated !== '' && ! str_contains($translated, 'MYMEMORY WARNING')) {
                        $translated = Str::limit($translated, 297, '...', preserveWords: true);
                        Cache::put('tr-about:'.md5($original), $translated, now()->addDays(30));
                        $items[$idx]['about'] = $translated;
                    }
                }
            }
        } catch (Throwable) {
            // Çeviri hatasında öneriler yine de döner
        }

        return $items;
    }

    private static function looksTurkish(string $text): bool
    {
        if (preg_match('/[çğıİöşüÇĞÖŞÜ]/u', $text)) {
            return true;
        }

        return (bool) preg_match('/\b(?:ve|ile|bir|bu|için|olan|olarak|kendi|oyun|oyna|dünya|keşfet)\b/iu', $text);
    }

    /** Kısa açıklama: etiketsiz, tek satır, en fazla 300 karakter (kelime ortasında kesmez). */
    private static function about(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        // Tamamı büyük harfli açılış cümlesi ("YENİ FANTASTİK AKSİYON...") cümle düzenine çevrilir.
        $text = preg_replace_callback('/^([^.!?]{8,}[.!?])\s/u', function ($m) {
            $sentence = $m[1];

            return mb_strtoupper($sentence, 'UTF-8') === $sentence
                ? mb_substr($sentence, 0, 1, 'UTF-8').mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], mb_substr($sentence, 1, null, 'UTF-8')), 'UTF-8').' '
                : $m[0];
        }, $text);

        return Str::limit($text, 297, '...', preserveWords: true);
    }

    /**
     * Harici kapak görselini bir kez public/uploads/covers altına indirir; Steam CDN 404/hız
     * sınırına takılmamak için yerel yol döner. İndirilemezse orijinal adresi korur.
     */
    public static function cacheCover(?string $url, string $name = 'cover'): ?string
    {
        if (! $url || ! Str::startsWith($url, ['https://', 'http://'])) {
            return $url;
        }

        $candidates = [$url];
        if (preg_match('#^(https://[^/]*steamstatic\.com/(?:store_item_assets/)?steam/apps/\d+/)#', $url, $m)) {
            $base = $m[1];
            $candidates = array_values(array_unique([
                $url,
                $base.'library_600x900.jpg',
                $base.'library_capsule.jpg',
                $base.'header.jpg',
            ]));
        }

        foreach ($candidates as $candidate) {
            try {
                $response = Http::timeout(8)->withHeaders(['User-Agent' => 'Mozilla/5.0'])->get($candidate);
                if (! $response->successful()) {
                    continue;
                }

                $bytes = $response->body();
                $info = strlen($bytes) >= 1024 ? @getimagesizefromstring($bytes) : false;
                if (! $info) {
                    continue;
                }

                $ext = match ($info['mime'] ?? '') {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };

                $dir = public_path('uploads/covers');
                if (! is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }

                $slug = Str::slug($name, '_') ?: 'game';
                $filename = $slug.'_'.substr(md5($candidate), 0, 10).'.'.$ext;
                file_put_contents($dir.'/'.$filename, $bytes);

                return 'uploads/covers/'.$filename;
            } catch (Throwable) {
                continue;
            }
        }

        return $url;
    }

    private static function fold(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }
}
