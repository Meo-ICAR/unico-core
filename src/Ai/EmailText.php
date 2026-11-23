<?php

namespace Unico\Core\Ai;

/**
 * Il testo di un'email pronto per l'AI, con meno token possibile: senza HTML, stile e script, con gli spazi ridotti, senza i messaggi citati
 * più in basso («Da:», «Inviato:», «Il giorno … ha scritto:», «-----Original Message-----») e tagliato a `$maxChars`.
 */
class EmailText
{
    public static function prepare(?string $text, ?string $html = null, int $maxChars = 4000, bool $stripQuoted = true): string
    {
        $raw = (string) ($text !== null && trim($text) !== '' ? $text : $html);
        $raw = preg_replace('#<(style|script)\b.*?</\1>#is', '', $raw) ?? $raw;
        $raw = preg_replace('#<(br|/p|/div|/tr|/li|/h[1-6])\b[^>]*>#i', "\n", $raw) ?? $raw;
        $raw = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($stripQuoted) {
            $raw = self::withoutQuoted($raw);
        }

        $raw = preg_replace('/[ \t\x{00A0}]+/u', ' ', $raw) ?? $raw;
        $raw = preg_replace("/\s*\n\s*/", "\n", $raw) ?? $raw;

        return mb_substr(trim($raw), 0, $maxChars);
    }

    /** Taglia dal primo segnale di messaggio citato, ma solo se prima c'è abbastanza testo nuovo (almeno 40 caratteri). */
    public static function withoutQuoted(string $text): string
    {
        $pattern = '/^\s*(?:-{2,}\s*(?:Messaggio originale|Original Message|Forwarded message|Messaggio inoltrato)|(?:Da|From)\s*:\s*.+|Inviato\s*:\s*.+|Il giorno .{5,80} ha scritto\s*:|On .{5,80} wrote\s*:|>{1}\s?.+)$/imu';

        if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return $text;
        }

        $head = substr($text, 0, (int) $m[0][1]);

        return mb_strlen(trim($head)) >= 40 ? $head : $text;
    }
}
