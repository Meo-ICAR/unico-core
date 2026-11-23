<?php

namespace Unico\Core\Ai;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Unico punto per chiamare l'API Messages di Anthropic con `Http`: restituisce la risposta Laravel (`->json()`, `->throw()`...) e
 * scrive nel registro centrale i token e il costo di ogni chiamata, anche di quelle fallite. Le app usano questo al posto di Http::post.
 */
class AnthropicClient
{
    public static function post(string $apiKey, array $payload, string $source, int $timeout = 60, ?Model $subject = null): Response
    {
        $started = microtime(true);

        try {
            $response = Http::withHeaders(self::headers($apiKey))
                ->timeout($timeout)->post('https://api.anthropic.com/v1/messages', $payload);
        } catch (Throwable $e) {
            AiUsageRecorder::record($source, $payload['model'] ?? null, [], 'error', null, self::ms($started), $subject);

            throw $e;
        }

        $usage = (array) ($response->json('usage') ?? []);

        AiUsageRecorder::record(
            $source,
            (string) ($response->json('model') ?? $payload['model'] ?? ''),
            [
                'input_tokens' => (int) ($usage['input_tokens'] ?? 0),
                'output_tokens' => (int) ($usage['output_tokens'] ?? 0),
                'cache_read_tokens' => (int) ($usage['cache_read_input_tokens'] ?? 0),
                'cache_write_tokens' => (int) ($usage['cache_creation_input_tokens'] ?? 0),
            ],
            $response->successful() ? 'ok' : 'error',
            $response->status(),
            self::ms($started),
            $subject,
        );

        return $response;
    }

    /**
     * Intestazioni dell'API. Una chiave utente non legata a un'area di lavoro (workspace) richiede anche `anthropic-workspace-id`:
     * si imposta con ANTHROPIC_WORKSPACE_ID (`unico-core.documents.ai.workspace_id`).
     *
     * @return array<string, string>
     */
    public static function headers(string $apiKey): array
    {
        $headers = ['x-api-key' => $apiKey, 'anthropic-version' => '2023-06-01'];

        if (filled($workspace = config('unico-core.documents.ai.workspace_id'))) {
            $headers['anthropic-workspace-id'] = (string) $workspace;
        }

        return $headers;
    }

    private static function ms(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
