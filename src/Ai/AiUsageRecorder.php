<?php

namespace Unico\Core\Ai;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;
use Unico\Core\Documents\AiCost;
use Unico\Core\Models\AiUsage;

/** Scrive nel registro centrale (`ai_usages`) una riga per chiamata. Non solleva mai errori: il registro non deve rompere la chiamata. */
class AiUsageRecorder
{
    /**
     * @param  array{input_tokens?: int, output_tokens?: int, cache_read_tokens?: int, cache_write_tokens?: int}  $usage
     */
    public static function record(string $source, ?string $model, array $usage = [], string $status = 'ok', ?int $httpStatus = null, ?int $durationMs = null, ?Model $subject = null): void
    {
        try {
            $in = (int) ($usage['input_tokens'] ?? 0);
            $out = (int) ($usage['output_tokens'] ?? 0);

            AiUsage::query()->create([
                'app' => self::app(),
                'source' => mb_substr($source, 0, 80),
                'model' => $model,
                'input_tokens' => $in,
                'output_tokens' => $out,
                'cache_read_tokens' => (int) ($usage['cache_read_tokens'] ?? 0),
                'cache_write_tokens' => (int) ($usage['cache_write_tokens'] ?? 0),
                'cost_usd' => $status === 'ok' && $model !== null ? AiCost::usd($in, $out, $model) : null,
                'status' => $status,
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'subject_type' => $subject === null ? null : $subject->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            // Mai messaggi o contenuti: solo la classe.
            Log::warning('Registro consumi AI non scritto', ['exception' => $e::class]);
        }
    }

    private static function app(): string
    {
        return mb_substr((string) (config('unico-core.app_name') ?: config('app.name', 'app')), 0, 60);
    }
}
