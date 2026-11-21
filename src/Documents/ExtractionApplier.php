<?php

namespace Unico\Core\Documents;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use Unico\Core\Models\Document;
use Unico\Core\Models\Fornitore;

/**
 * Porta i dati letti da un documento (ultima analisi `extraction`) sul documento stesso e, se l'intestatario è un produttore, sul suo record.
 * Completa solo i campi vuoti. La residenza è gestita da DocumentResidence (produttore in `branches`, cliente in `addresses`).
 */
class ExtractionApplier
{
    /** profilo => campo della lettura con la data di emissione */
    private const ISSUE_DATE = [
        'attestato_formazione' => 'issue_date', 'casellario' => 'issue_date', 'certificato_residenza' => 'issue_date', 'visura_impresa' => 'report_date',
        'dichiarazione_onorabilita' => 'declaration_date', 'enasarco' => 'operation_date', 'contratto_agenzia' => 'contract_date', 'titolo_studio' => 'date',
    ];

    /** profilo => campo della lettura con il numero/protocollo del documento */
    private const NUMBER = ['attestato_formazione' => 'certificate_number', 'casellario' => 'protocol', 'enasarco' => 'protocol', 'visura_impresa' => 'rea'];

    /** @return list<string> campi compilati, nel formato «documento.campo» o «fornitore.campo» */
    public function apply(Document $document): array
    {
        $document->loadMissing('documentType');
        $kind = $document->documentType?->ai_kind;
        $fields = $kind === null ? null : $document->analyses()->where('kind', 'extraction')->latest('id')->first()?->result['fields'] ?? null;

        if (! is_array($fields)) {
            return [];
        }

        $text = fn (string $key): ?string => ($value = trim((string) ($fields[$key] ?? ''))) === '' ? null : $value;
        $written = [];

        // Dati del documento.
        $own = array_filter([
            'emitted_at' => ($date = $this->date($text(self::ISSUE_DATE[$kind] ?? ''))) === null ? null : $date,
            'docnumber' => $text(self::NUMBER[$kind] ?? ''),
            'training_hours' => $kind === 'attestato_formazione' ? $this->number($text('hours')) : null,
            'training_organization' => $kind === 'attestato_formazione' ? $this->trainingBody($document, $fields) : null,
        ], fn (mixed $v): bool => $v !== null);

        // Per i file importati da SharePoint `emitted_at` è la data di modifica del file: la data scritta sul documento è più giusta e la sostituisce.
        if (isset($own['emitted_at']) && $document->app_drive_id !== null && $document->emitted_at?->toDateString() !== $own['emitted_at']) {
            $document->forceFill(['emitted_at' => $own['emitted_at']])->save();
            $written[] = 'documento.emitted_at';
            unset($own['emitted_at']);
        }

        foreach ($this->fill($document, $own) as $key) {
            $written[] = "documento.$key";
        }

        // Il tipo di un attestato segue le ore e l'ente letti (15h OAM, 30h IVASS...), non il nome del file.
        if ($kind === 'attestato_formazione' && ($type = $this->trainingType($document, $fields)) !== null && $type !== (int) $document->document_type_id) {
            $document->forceFill(['document_type_id' => $type])->save();
            $document->unsetRelation('documentType');
            $written[] = 'documento.document_type_id';
        }

        // Dati del produttore.
        $subject = $document->documentable;

        if ($subject instanceof Fornitore) {
            $values = match ($kind) {
                'enasarco' => ['cf' => $this->upper($text('fiscal_code')), 'enasarco' => $this->mandate($text('mandate_kind'))],
                'visura_impresa' => ['cf' => $this->upper($text('fiscal_code')), 'piva' => $this->digits($text('vat_number')), 'pec' => $this->lower($text('pec'))],
                'contratto_agenzia' => ['cf' => $this->upper($text('fiscal_code')), 'piva' => $this->digits($text('vat_number')), 'stipulated_at' => $this->date($text('contract_date'))],
                'dichiarazione_onorabilita', 'casellario', 'certificato_residenza' => ['cf' => $this->validTaxCode($text('fiscal_code'))],
                default => [],
            };

            foreach ($this->fill($subject, array_filter($values, fn (mixed $v): bool => $v !== null)) as $key) {
                $written[] = "fornitore.$key";
            }
        }

        if ($kind === 'certificato_residenza' && (new DocumentResidence)->apply($document)) {
            $written[] = 'residenza';
        }

        return $written;
    }

    /** @param array<string, mixed> $values @return list<string> */
    private function fill(Model $model, array $values): array
    {
        $empty = array_filter($values, fn (mixed $value, string $key): bool => blank($model->{$key}), ARRAY_FILTER_USE_BOTH);

        if ($empty !== []) {
            $model->forceFill($empty)->save();
        }

        return array_keys($empty);
    }

    /** Il tipo documento «Formazione Nh ...» che corrisponde alle ore e all'ente letti; null se non ce n'è uno solo. */
    private function trainingType(Document $document, array $fields): ?int
    {
        $hours = $this->number(trim((string) ($fields['hours'] ?? '')) ?: null);
        $body = $this->trainingBody($document, $fields);

        if ($hours === null) {
            return null;
        }

        $candidates = \Unico\Core\Models\DocumentType::query()->where('ai_kind', 'attestato_formazione')->get()
            ->filter(fn ($type): bool => preg_match('/\b'.$hours.'\s*h\b/i', (string) $type->name) === 1)
            ->filter(fn ($type): bool => $body === null || str_contains(mb_strtoupper((string) $type->name), $body));

        return $candidates->count() === 1 ? (int) $candidates->first()->getKey() : null;
    }

    /** `documents.training_organization` è un elenco chiuso (interna, OAM, IVASS, PRIVACY): si ricava dal tipo documento e dal testo letto. */
    private function trainingBody(Document $document, array $fields): ?string
    {
        $haystack = mb_strtoupper(($document->documentType?->name ?? '').' '.($fields['course'] ?? '').' '.($fields['organization'] ?? ''));

        return match (true) {
            str_contains($haystack, 'IVASS') => 'IVASS',
            str_contains($haystack, 'OAM') => 'OAM',
            str_contains($haystack, 'PRIVACY') || str_contains($haystack, 'GDPR') => 'PRIVACY',
            default => null,
        };
    }

    private function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function number(?string $value): ?int
    {
        return $value !== null && preg_match('/\d+/', $value, $m) ? (int) $m[0] : null;
    }

    private function digits(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return strlen($digits) === 11 ? $digits : null;
    }

    private function upper(?string $value): ?string
    {
        return $value === null ? null : strtoupper(str_replace(' ', '', $value));
    }

    private function lower(?string $value): ?string
    {
        return $value === null ? null : strtolower($value);
    }

    /** Solo un codice fiscale completo (16 caratteri): quelli letti a mano o tagliati si scartano. */
    private function validTaxCode(?string $value): ?string
    {
        $code = $this->upper($value);

        return $code !== null && preg_match('/^[A-Z]{6}\d{2}[A-Z]\d{2}[A-Z]\d{3}[A-Z]$/', $code) ? $code : null;
    }

    private function mandate(?string $kind): ?string
    {
        return match (strtoupper((string) $kind)) {
            'PLURI' => 'plurimandatario',
            'MONO' => 'monomandatario',
            default => null,
        };
    }
}
