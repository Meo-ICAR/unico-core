<?php

namespace Unico\Core\Ai;

use RuntimeException;
use Unico\Core\Documents\ReadCache;

/**
 * Chiamata all'AI su un testo breve (email, messaggi) con risposta JSON validata da uno schema, con i costi ridotti: modello economico
 * (`unico-core.documents.ai.text_model`) e modello principale solo se `$escalate` lo chiede (lettura poco sicura o caso delicato);
 * la risposta a un testo già visto si riprende dalla cache. Ogni chiamata è nel registro dei consumi (`ai_usages`) con `$source`.
 */
class StructuredText
{
    /**
     * @param  array<string,mixed>  $schema
     * @param  callable(array<string,mixed>): bool|null  $escalate  true se la risposta va rifatta con il modello principale
     * @return array<string,mixed>
     *
     * @throws RuntimeException se manca la chiave o l'API risponde con un errore
     */
    public static function run(string $source, string $system, string $user, array $schema, ?callable $escalate = null, int $maxTokens = 600): array
    {
        $key = (string) config('unico-core.documents.ai.api_key');

        if ($key === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY non configurata.');
        }

        $cacheKind = 't:'.md5($system.json_encode($schema).$maxTokens);

        if (($hit = ReadCache::get($cacheKind, $user)) !== null) {
            return $hit;
        }

        $main = (string) config('unico-core.documents.ai.model');
        $cheap = (string) (config('unico-core.documents.ai.text_model') ?: $main);

        $data = self::call($key, $cheap, $source, $system, $user, $schema, $maxTokens);

        if ($cheap !== $main && $escalate !== null && $escalate($data)) {
            $data = self::call($key, $main, $source, $system, $user, $schema, $maxTokens);
        }

        ReadCache::put($cacheKind, $user, $data);

        return $data;
    }

    /** @param array<string,mixed> $schema @return array<string,mixed> */
    private static function call(string $key, string $model, string $source, string $system, string $user, array $schema, int $maxTokens): array
    {
        $response = AnthropicClient::post($key, [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $user]],
            'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
        ], $source, 60);

        if ($response->failed()) {
            throw new RuntimeException('API Claude: HTTP '.$response->status().' '.mb_substr((string) $response->json('error.message'), 0, 200));
        }

        $text = (string) (collect($response->json('content'))->firstWhere('type', 'text')['text'] ?? '');

        return json_decode($text, true) ?: [];
    }
}
