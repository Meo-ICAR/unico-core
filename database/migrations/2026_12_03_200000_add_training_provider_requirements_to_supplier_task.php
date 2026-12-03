<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TASK_NAME = 'Fornitori-Privacy';

    /** Nome => descrizione: documenti dei fornitori di formazione e-learning (Circolare OAM 71/26, artt. 8, 9 e 10). */
    private const TYPES = [
        'Certificazione di qualità ente di formazione' => 'ISO 9001 settore EA 37, ASFOR, AACSB, EQUIS o AMBA aggiornata, oppure attestazione di appartenenza a un\'università (Circolare OAM 71/26, art. 10).',
        'Attestazione conformità piattaforma e-learning OAM' => 'Dichiarazione del fornitore che la piattaforma LMS rispetta gli artt. 8 e 9 della Circolare OAM 71/26 (SCORM, tracciamento tempi, test per modulo, no accelerazione, accesso singolo) e fornisce i report del corso.',
    ];

    public function getConnection()
    {
        return config('unico-core.connection');
    }

    /**
     * Estende il plico Fornitori-Privacy con la fase `formazione`, obbligatoria per i fornitori di corsi e-learning.
     * Ripetibile: ciò che esiste non si tocca.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        if (! $schema->hasTable('tasks') || ! $schema->hasTable('document_requirements') || ! $schema->hasTable('document_types')) {
            return;
        }

        $db = DB::connection($this->getConnection());
        $taskId = $db->table('tasks')->where('name', self::TASK_NAME)->value('id');

        if ($taskId === null) {
            return;
        }

        $now = now();
        $order = (int) $db->table('document_requirements')->where('task_id', $taskId)->max('sort_order');

        foreach (self::TYPES as $name => $description) {
            $typeId = $db->table('document_types')->where('name', $name)->whereNull('deleted_at')->value('id')
                ?? $db->table('document_types')->insertGetId([
                    'name' => $name,
                    'description' => $description,
                    'slug' => str($name)->slug()->toString(),
                    'source' => 'fornitore',
                    'is_monitored' => str_contains($name, 'Certificazione'),
                    'duration' => 1,
                    'duration_unit' => 'years',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($db->table('document_requirements')->where('task_id', $taskId)->where('document_type_id', $typeId)->exists()) {
                continue;
            }

            $db->table('document_requirements')->insert([
                'task_id' => $taskId,
                'document_type_id' => $typeId,
                'is_required' => false,
                'sort_order' => $order += 10,
                'phase' => 'formazione',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void {}
};
