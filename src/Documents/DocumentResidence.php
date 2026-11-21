<?php

namespace Unico\Core\Documents;

use Unico\Core\Models\Branch;
use Unico\Core\Models\Client;
use Unico\Core\Models\Company;
use Unico\Core\Models\Document;
use Unico\Core\Models\Fornitore;
use Unico\Core\Support\ComuneResolver;

/**
 * Porta la residenza letta dal certificato di residenza (`ai_kind` = certificato_residenza) dove va a seconda di chi è l'intestatario:
 * il produttore (fornitore) in `branches` (sede collegata con branchable), il cliente in `addresses` (tipo Residenza).
 * Completa solo i campi vuoti, senza sovrascrivere.
 */
class DocumentResidence
{
    private const RESIDENCE_TYPE = 1;

    /** false se il documento non è un certificato letto o l'intestatario non è né un fornitore né un cliente. */
    public function apply(Document $document): bool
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
        [$street, $number] = $this->split($text('street'));
        $place = (new ComuneResolver)->resolve($text('city'), $text('province'));
        $subject = $document->documentable;

        if ($subject instanceof Fornitore) {
            $this->branch($subject, $document->company_id, array_filter([
                'address' => $street, 'street_number' => $number, 'city' => $text('city'), 'province' => $place['province'] ?? $text('province'), 'region' => $place['region'], 'zip_code' => $text('zip'),
            ], fn (?string $v): bool => $v !== null));

            return true;
        }

        if ($subject instanceof Client) {
            $this->address($subject, array_filter([
                'street' => $street, 'numero' => $number, 'city' => $text('city'), 'province' => $text('province'), 'zip_code' => $text('zip'),
            ], fn (?string $v): bool => $v !== null));

            return true;
        }

        return false;
    }

    /** @return array{0: ?string, 1: ?string} via e numero civico («VIA TORREBIANCA 27» => via, 27) */
    private function split(?string $street): array
    {
        if ($street !== null && preg_match('/^(.*?)[,\s]+(?:N\.?\s*)?(\d+[\/\w-]*)$/u', $street, $m)) {
            return [trim($m[1]), $m[2]];
        }

        return [$street, null];
    }

    /** @param array<string, string> $values */
    private function branch(Fornitore $fornitore, ?int $companyId, array $values): void
    {
        if ($values === []) {
            return;
        }

        // Nelle sedi esistenti via e città sono in maiuscole/minuscole («Via Diocleziano», «Napoli»), non in stampatello.
        foreach (['address', 'city'] as $key) {
            if (isset($values[$key])) {
                $values[$key] = mb_convert_case($values[$key], MB_CASE_TITLE);
            }
        }

        // La sede di residenza è quella nel comune del certificato: un produttore può avere più sedi (es. la sede legale dell'impresa).
        $branch = Branch::query()->where('branchable_type', 'fornitore')->where('branchable_id', $fornitore->getKey())
            ->whereRaw('LOWER(city) = ?', [mb_strtolower((string) ($values['city'] ?? ''))])->first();

        if ($branch === null) {
            Branch::query()->create([
                'company_id' => $fornitore->company_id ?? $companyId ?? Company::query()->value('id'),
                'name' => 'Sede di '.mb_convert_case($values['city'] ?? 'residenza', MB_CASE_TITLE),
                'branchable_type' => 'fornitore',
                'branchable_id' => $fornitore->getKey(),
                'is_main_office' => false,
                'is_active' => true,
            ] + $values);

            return;
        }

        $this->fillEmpty($branch, $values);
    }

    /** @param array<string, string> $values */
    private function address(Client $client, array $values): void
    {
        if ($values === []) {
            return;
        }

        $existing = $client->addresses()->where('address_type_id', self::RESIDENCE_TYPE)->first();

        if ($existing === null) {
            $client->addresses()->create(['name' => 'Residenza', 'address_type_id' => self::RESIDENCE_TYPE] + $values);

            return;
        }

        $this->fillEmpty($existing, $values);
    }

    /** @param array<string, string> $values */
    private function fillEmpty(\Illuminate\Database\Eloquent\Model $model, array $values): void
    {
        $empty = array_filter($values, fn (string $value, string $key): bool => blank($model->{$key}), ARRAY_FILTER_USE_BOTH);

        if ($empty !== []) {
            $model->forceFill($empty)->save();
        }
    }
}
