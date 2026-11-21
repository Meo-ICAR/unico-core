<?php

namespace Unico\Core\Documents;

use Unico\Core\Models\Document;
use Unico\Core\Models\Fornitore;

/** Porta la residenza letta dal certificato di residenza (`ai_kind` = certificato_residenza) sull'anagrafica del fornitore. */
class FornitoreResidence
{
    /** Completa solo i campi vuoti (indirizzo, comune, cap, prov); false se il documento non è un certificato letto. */
    public function apply(Fornitore $fornitore, Document $document): bool
    {
        $document->loadMissing('documentType');

        if ($document->documentType?->ai_kind !== 'certificato_residenza') {
            return false;
        }

        $fields = $document->analyses()->where('kind', 'extraction')->latest('id')->first()?->result['fields'] ?? null;

        if (! is_array($fields)) {
            return false;
        }

        $text = fn (string $key): ?string => ($value = trim((string) ($fields[$key] ?? ''))) === '' ? null : mb_strtoupper($value);

        $values = array_filter([
            'indirizzo' => $text('street'),
            'comune' => $text('city'),
            'prov' => $text('province'),
            'cap' => $text('zip'),
        ], fn (?string $value, string $key): bool => $value !== null && blank($fornitore->{$key}), ARRAY_FILTER_USE_BOTH);

        if ($values !== []) {
            $fornitore->forceFill($values)->save();
        }

        return true;
    }
}
