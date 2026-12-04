<?php

namespace Unico\Core\Documents;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Riunisce in un solo tipo documento le varianti numerate («Busta paga 1, 2, 3») e di periodo («corrente», «precedente», «in corso»).
 * Il numero di documenti distinti attesi (uno per periodo) non sta più nel nome ma in `expected_count`: sul requisito del task
 * (`document_requirements.expected_count`) e, come default, sul tipo (`document_types.expected_count`).
 *
 * Tipi e varianti si riconoscono per nome, mai per id. Idempotente: le varianti già unite (soft-delete) non si ritrovano.
 */
class DocumentTypeConsolidator
{
    /**
     * Tipo da tenere (nome), eventuale nuovo nome e nomi delle varianti da unire.
     *
     * @var list<array{survivor: string, rename: ?string, losers: list<string>}>
     */
    public const MERGES = [
        ['survivor' => 'Busta paga', 'rename' => null, 'losers' => ['Busta paga 1', 'Busta paga 2', 'Busta paga 3', 'Busta paga corrente', 'Busta paga precedente', 'Busta paga in corso']],
        ['survivor' => 'Certificazione Unica (CU)', 'rename' => null, 'losers' => ['Certificazione Unica (CU) 1', 'Certificazione Unica (CU) 2', 'Certificazione Unica (CU) corrente', 'Certificazione Unica (CU) in corso']],
        ['survivor' => 'Cedolino Pensione', 'rename' => null, 'losers' => ['Cedolino pensione 1', 'Cedolino pensione 2', 'Cedolino pensione 3']],
        ['survivor' => 'Dichiarazione dei redditi (ditte individuali e società di persone)', 'rename' => null, 'losers' => ['Dichiarazione dei redditi 1', 'Dichiarazione dei redditi 2']],
        ['survivor' => 'Estratto conto trimestrale 1', 'rename' => 'Estratto conto trimestrale', 'losers' => ['Estratto conto trimestrale 2']],
    ];

    /** Tabelle con una colonna document_type_id da ripuntare sul tipo tenuto (oltre ai requisiti). */
    private const REFERENCES = ['documents', 'document_requests', 'process_task_items', 'pdf_modules'];

    /** Colonne che identificano un requisito: righe uguali su queste e di tipi diversi si fondono in una. */
    private const REQUIREMENT_KEY = ['task_id', 'tipoprodotto_id', 'tipoprodotto_sub_id', 'documentable', 'client_roles', 'phase', 'signer_model'];

    private ConnectionInterface $db;

    public function __construct(?ConnectionInterface $db = null)
    {
        $this->db = $db ?? DB::connection(config('unico-core.connection'));
    }

    /**
     * Esegue l'unione. Senza `$commit` la transazione si annulla alla fine: il report è quello che succederebbe.
     *
     * @return list<array{survivor: string, survivor_id: int, losers: list<int>, repointed: array<string, int>, requirements_merged: int, expected_count: int}>
     */
    public function consolidate(bool $commit): array
    {
        if (! Schema::connection($this->db->getName())->hasColumn('document_types', 'expected_count')
            || ! Schema::connection($this->db->getName())->hasColumn('document_requirements', 'expected_count')) {
            throw new RuntimeException('Mancano le colonne expected_count: eseguire prima la migration add_requirement_defaults_to_document_types.');
        }

        $this->db->beginTransaction();

        try {
            $report = [];

            foreach (self::MERGES as $merge) {
                $result = $this->merge($merge['survivor'], $merge['rename'], $merge['losers']);

                if ($result !== null) {
                    $report[] = $result;
                }
            }

            $commit ? $this->db->commit() : $this->db->rollBack();
        } catch (Throwable $e) {
            $this->db->rollBack();

            throw $e;
        }

        return $report;
    }

    /**
     * @param  list<string>  $loserNames
     * @return array{survivor: string, survivor_id: int, losers: list<int>, repointed: array<string, int>, requirements_merged: int, expected_count: int}|null
     */
    private function merge(string $survivorName, ?string $rename, array $loserNames): ?array
    {
        $survivor = $this->activeTypes()->whereIn('name', array_filter([$survivorName, $rename]))->orderBy('id')->first();

        if ($survivor === null) {
            return null;
        }

        $losers = $this->activeTypes()->whereIn('name', $loserNames)->where('id', '!=', $survivor->id)->orderBy('id')->get(['id', 'slug']);

        $repointed = [];
        $requirementsMerged = 0;
        $expectedCount = 1;

        if ($losers->isNotEmpty()) {
            $ids = $losers->pluck('id')->all();

            $merged = $this->mergeRequirements($survivor->id, $ids);
            $requirementsMerged = $merged['merged'];
            $expectedCount = $merged['expected_count'];

            foreach (self::REFERENCES as $table) {
                if (Schema::connection($this->db->getName())->hasTable($table) && Schema::connection($this->db->getName())->hasColumn($table, 'document_type_id')) {
                    $repointed[$table] = $this->db->table($table)->whereIn('document_type_id', $ids)->update(['document_type_id' => $survivor->id]);
                }
            }

            $repointed['task_document_types'] = $this->repointLegacyPivot($survivor->id, $ids);
            $this->db->table('document_types')->whereIn('renewed_by_id', $ids)->update(['renewed_by_id' => $survivor->id]);

            foreach ($losers as $loser) {
                $this->db->table('document_types')->where('id', $loser->id)->update([
                    'code' => null,
                    'slug' => $loser->slug !== null ? $loser->slug.'-merged-'.$loser->id : null,
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->db->table('document_types')->where('id', $survivor->id)->update(array_filter([
            'name' => $rename,
            'expected_count' => max((int) $survivor->expected_count, $expectedCount),
            'updated_at' => now(),
        ], fn ($value) => $value !== null));

        return [
            'survivor' => $rename ?? $survivorName,
            'survivor_id' => (int) $survivor->id,
            'losers' => $losers->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'repointed' => $repointed,
            'requirements_merged' => $requirementsMerged,
            'expected_count' => max((int) $survivor->expected_count, $expectedCount),
        ];
    }

    /**
     * Ripunta i requisiti delle varianti sul tipo tenuto. Le righe dello stesso task (stessa chiave) si fondono in una,
     * con `expected_count` pari al numero di tipi fusi e `is_required`/`request_to_issuer` veri se lo è almeno una.
     *
     * @param  list<int>  $loserIds
     * @return array{merged: int, expected_count: int}
     */
    private function mergeRequirements(int $survivorId, array $loserIds): array
    {
        $rows = $this->db->table('document_requirements')->whereIn('document_type_id', [$survivorId, ...$loserIds])->orderBy('id')->get();
        $groups = [];

        foreach ($rows as $row) {
            $groups[json_encode(array_map(fn (string $column) => $row->{$column}, self::REQUIREMENT_KEY))][] = $row;
        }

        $merged = 0;
        $maxCount = 1;

        foreach ($groups as $group) {
            $keeper = collect($group)->firstWhere('document_type_id', $survivorId) ?? $group[0];
            $count = max(count($group), (int) ($keeper->expected_count ?? 1));
            $maxCount = max($maxCount, $count);

            $this->db->table('document_requirements')->where('id', $keeper->id)->update([
                'document_type_id' => $survivorId,
                'is_required' => collect($group)->contains(fn ($row) => (bool) $row->is_required),
                'request_to_issuer' => collect($group)->contains(fn ($row) => (bool) $row->request_to_issuer),
                'expected_count' => $count > 1 ? $count : null,
                'sort_order' => collect($group)->min('sort_order'),
                'updated_at' => now(),
            ]);

            $extraIds = collect($group)->pluck('id')->reject(fn ($id) => $id === $keeper->id)->all();

            if ($extraIds !== []) {
                $this->db->table('document_requirements')->whereIn('id', $extraIds)->delete();
                $merged += count($extraIds);
            }
        }

        return ['merged' => $merged, 'expected_count' => $maxCount];
    }

    /**
     * Tabella legacy task_document_types: stesso criterio dei requisiti (una riga per task e tipo).
     *
     * @param  list<int>  $loserIds
     */
    private function repointLegacyPivot(int $survivorId, array $loserIds): int
    {
        if (! Schema::connection($this->db->getName())->hasTable('task_document_types')) {
            return 0;
        }

        $count = 0;

        foreach ($this->db->table('task_document_types')->whereIn('document_type_id', $loserIds)->orderBy('id')->get(['id', 'task_id']) as $row) {
            $alreadyThere = $this->db->table('task_document_types')->where('task_id', $row->task_id)->where('document_type_id', $survivorId)->exists();

            if ($alreadyThere) {
                $this->db->table('task_document_types')->where('id', $row->id)->delete();
            } else {
                $this->db->table('task_document_types')->where('id', $row->id)->update(['document_type_id' => $survivorId]);
            }

            $count++;
        }

        return $count;
    }

    private function activeTypes(): \Illuminate\Database\Query\Builder
    {
        return $this->db->table('document_types')->whereNull('deleted_at');
    }
}
