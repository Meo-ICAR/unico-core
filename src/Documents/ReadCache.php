<?php

namespace Unico\Core\Documents;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Letture già fatte, per impronta del file (sha256) e profilo: lo stesso file caricato per più soggetti, o riletto, non si paga due volte.
 * Si conserva solo una lettura completa. Usa lo store di cache dell'app (`unico-core.documents.ai.cache.store`, default quello dell'app).
 */
class ReadCache
{
    public static function get(string $kind, string $bytes): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        try {
            $hit = Cache::store(config('unico-core.documents.ai.cache.store'))->get(self::key($kind, $bytes));

            return is_array($hit) ? $hit : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $fields */
    public static function put(string $kind, string $bytes, array $fields): void
    {
        if (! self::enabled()) {
            return;
        }

        try {
            Cache::store(config('unico-core.documents.ai.cache.store'))->put(self::key($kind, $bytes), $fields, now()->addDays((int) config('unico-core.documents.ai.cache.ttl_days', 90)));
        } catch (Throwable) {
            // La cache è solo un risparmio: se manca, si legge di nuovo.
        }
    }

    private static function enabled(): bool
    {
        return (bool) config('unico-core.documents.ai.cache.enabled', true);
    }

    private static function key(string $kind, string $bytes): string
    {
        return 'unico-core:read:'.$kind.':'.hash('sha256', $bytes);
    }
}
