<?php

namespace Unico\Core\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Unico\Core\Concerns\UsesOwningAppConnection;
use Unico\Core\MorphMap;
use Unico\Core\Tests\Support\CoreDatabase;

/** Ogni modello legge dalla propria tabella e tutte le sue relazioni usano colonne esistenti. */
class ModelsSmokeTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        CoreDatabase::migrateFresh();
    }

    /** @return array<int, class-string<Model>> */
    private function models(): array
    {
        $classes = [];
        foreach (glob(__DIR__.'/../src/Models/*.php') as $file) {
            $class = 'Unico\\Core\\Models\\'.basename($file, '.php');
            if (is_subclass_of($class, Model::class)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /** Tabelle spostate nel database dell'unica app che le usa: non fanno parte dello schema core. */
    private function isOwnedByOneApp(string $class): bool
    {
        return in_array(UsesOwningAppConnection::class, class_uses_recursive($class), true);
    }

    public function test_every_core_table_has_a_model(): void
    {
        $tables = array_map(
            fn ($r) => array_values((array) $r)[0],
            CoreDatabase::$capsule->getConnection('core')->select('show tables'),
        );
        $modelTables = array_map(fn ($c) => (new $c)->getTable(), $this->models());

        $this->assertSame([], array_values(array_diff($tables, $modelTables, self::TABLES_WITHOUT_CORE_MODEL)));
    }

    /**
     * Tabelle che il database di prova contiene ma che non hanno un modello nel core: tecniche di Laravel,
     * di proprietà di una sola app (che ha il proprio modello) o legacy. Una tabella nuova e condivisa
     * deve avere un modello qui, oppure va aggiunta a questo elenco con una ragione.
     *
     * @var array<int, string>
     */
    private const TABLES_WITHOUT_CORE_MODEL = [
        // Tecniche di Laravel
        'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'notifications',
        'password_reset_tokens', 'personal_access_tokens',
        // unicobpm
        'processes', 'process_instances', 'process_tasks', 'process_task_items', 'process_task_item_answers',
        'process_task_executions', 'process_task_raci', 'process_triggers', 'process_postponements',
        'process_email_replies', 'external_events', 'outbound_calls', 'webhook_endpoints',
        // unicocoge
        'proformas', 'provvigioni', 'fatturas', 'invoices', 'invoiceins', 'sales_invoices', 'purchase_invoices',
        'prima_nota_configs', 'prima_nota_entries', 'coges', 'compensos', 'enasarcos', 'firrs',
        'listini_provvigionali', 'listini_provvigionali_voci', 'fornitori_listini_provvigionali',
        'vcoge', 'venasarcotot', 'venasarcotrimestre',
        // unicofinance: preventivi, flussi, checklist, KYC, pratiche
        'quote_band_bounds', 'quote_contract_types', 'quote_durations', 'quote_employment_map',
        'quote_employment_types', 'quote_simulations', 'financing_quotes', 'loan_requests',
        'flows', 'flow_checks', 'flow_node_jumps', 'flow_node_options', 'flow_nodes',
        'checklists', 'checklist_answers', 'checklist_items', 'checklist_submissions',
        'kyc_beneficial_owners', 'kyc_questionnaires', 'conversations', 'conversation_messages',
        'ai_action_drafts', 'client_pratiches', 'finanziamento_documents', 'task_document_types',
        'requisito_tipo_finanziamento', 'pratica_document_requests', 'pratica_documents', 'pratica_fields',
        'pratica_leads', 'pratica_requisiti', 'pratica_requisiti_operativi',
        // unicooam
        'oam_archivi', 'oam_archivio_righe',
        // backups3
        'backupdb', 'backupdb_files', 'backupdb_restores', 'backupenv', 'backupenv_files', 'backupenv_restores',
        // API e agenti
        'agent_api_clients', 'api_clients', 'api_calls', 'api_logs',
        // legacy e di servizio
        '_etl_id_map', 'tmpfornitoriemail', 'pratiches_statos', 'provvigioni_statos', 'tipo_prodottos',
        'energy_suppliers', 'products', 'company_products', 'attachments',
    ];

    public function test_every_model_reads_from_the_core_connection(): void
    {
        foreach ($this->models() as $class) {
            if ($this->isOwnedByOneApp($class)) {
                continue;
            }
            $this->assertSame('core', (new $class)->getConnectionName(), $class);
            $class::query()->limit(1)->get();
            $this->addToAssertionCount(1);
        }
    }

    public function test_every_relation_uses_existing_columns(): void
    {
        $checked = 0;
        foreach ($this->models() as $class) {
            if ($this->isOwnedByOneApp($class)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $method->getReturnType()?->getName();
                if ($method->class !== $class || ! $type || ! is_subclass_of($type, Relation::class) || $type === MorphTo::class) {
                    continue;
                }
                $related = (new $class)->{$method->name}()->getRelated();
                if ($this->isOwnedByOneApp($related::class)) {
                    continue;
                }
                $class::query()->has($method->name)->count();
                $checked++;
            }
        }

        $this->assertTrue($checked > 80);
    }

    public function test_morph_map_points_to_real_models_with_unique_aliases(): void
    {
        $map = MorphMap::all();

        foreach ($map as $alias => $class) {
            $this->assertTrue(is_subclass_of($class, Model::class), "$alias → $class");
            $this->assertSame(strtolower($alias), $alias);
        }
        $this->assertSame($map['cliente'], $map['clienti']);
        unset($map['clienti']);
        $this->assertSame(count($map), count(array_unique(array_values($map))));
    }
}
