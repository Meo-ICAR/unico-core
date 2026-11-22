<?php

namespace Unico\Core\Documents;

/** Costo in dollari di una chiamata AI, dai token e dai prezzi per milione di token in configurazione. */
class AiCost
{
    /** Costo di una chiamata: prezzi del modello in `unico-core.documents.ai.prices`, altrimenti i prezzi unici `price_input` / `price_output`. */
    public static function usd(int $inputTokens, int $outputTokens, ?string $model = null): ?float
    {
        $price = $model === null ? null : config('unico-core.documents.ai.prices.'.$model);
        $in = $price[0] ?? config('unico-core.documents.ai.price_input');
        $out = $price[1] ?? config('unico-core.documents.ai.price_output');

        if ($in === null || $out === null) {
            return null;
        }

        return round(($inputTokens * (float) $in + $outputTokens * (float) $out) / 1_000_000, 6);
    }

    /**
     * Costo di tutte le chiamate di una lettura (ognuna al prezzo del suo modello); null se di qualche chiamata non si conosce il prezzo.
     *
     * @param  list<array{model: string, input_tokens: int, output_tokens: int}>  $calls
     */
    public static function forCalls(array $calls): ?float
    {
        $total = 0.0;

        foreach ($calls as $call) {
            $cost = self::usd($call['input_tokens'], $call['output_tokens'], $call['model']);

            if ($cost === null) {
                return null;
            }

            $total += $cost;
        }

        return round($total, 6);
    }
}
