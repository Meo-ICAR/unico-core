<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TASK_NAME = 'Fornitori-Privacy';

    /**
     * Tipi documento del plico privacy del fornitore che mancano: nome => [descrizione, monitorato, durata in anni].
     * Gli altri (Nomina Responsabile, Contratto fornitore, Polizza RC...) esistono già e si riusano per nome.
     */
    private const NEW_TYPES = [
        'Questionario di due diligence privacy fornitore' => ['Questionario di audit o due diligence compilato dal fornitore (misure tecniche e organizzative, art. 28 GDPR).', true, 1],
        'Certificazione di sicurezza fornitore (ISO 27001 / SOC 2)' => ['Certificato ISO/IEC 27001, report SOC 2 o attestazione equivalente del fornitore.', true, 1],
        'Elenco sub-responsabili e autorizzazione' => ['Elenco dei sub-responsabili del fornitore e autorizzazione (specifica o generale) del titolare, art. 28 par. 2.', false, null],
        'Trasferimenti extra SEE (SCC / DPF e TIA)' => ['Clausole contrattuali standard o adesione al Data Privacy Framework, con valutazione d\'impatto del trasferimento (TIA).', false, null],
        'Polizza cyber del fornitore' => ['Polizza di assicurazione cyber risk del fornitore.', true, 1],
        'Continuità operativa e uscita dal servizio' => ['Piano di continuità operativa, disaster recovery e condizioni di restituzione o cancellazione dei dati a fine servizio.', false, null],
        'Referente privacy e contatto data breach del fornitore' => ['Nominativo del referente/DPO e canale per le notifiche di violazione dei dati (art. 33 par. 2); registro dei trattamenti del responsabile (art. 30 par. 2).', false, null],
    ];

    /**
     * Requisiti: [tipo documento, obbligatorio, fase]. Fase `extra_see` solo se il fornitore trasferisce dati fuori dal SEE;
     * `esternalizzazione` per i servizi essenziali o importanti (outsourcing, OAM).
     */
    private const REQUIREMENTS = [
        ['Contratto fornitore', true, 'base'],
        ['Nomina Responsabile', true, 'base'],
        ['Questionario di due diligence privacy fornitore', true, 'base'],
        ['Certificazione di sicurezza fornitore (ISO 27001 / SOC 2)', false, 'base'],
        ['Elenco sub-responsabili e autorizzazione', true, 'base'],
        ['Referente privacy e contatto data breach del fornitore', true, 'base'],
        ['Trasferimenti extra SEE (SCC / DPF e TIA)', false, 'extra_see'],
        ['Polizza cyber del fornitore', false, 'esternalizzazione'],
        ['Continuità operativa e uscita dal servizio', false, 'esternalizzazione'],
    ];

    public function getConnection()
    {
        return config('unico-core.connection');
    }

    /**
     * Plico documentale dei fornitori che trattano dati (responsabili esterni di unicogdpr, alias `external_processor`):
     * un task sui fornitori attivi con i documenti richiesti oltre alla nomina. Ripetibile: ciò che esiste non si tocca.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        if (! $schema->hasTable('tasks') || ! $schema->hasTable('document_requirements') || ! $schema->hasTable('document_types')) {
            return;
        }

        $db = DB::connection($this->getConnection());
        $now = now();

        foreach (self::NEW_TYPES as $name => [$description, $monitored, $years]) {
            if ($db->table('document_types')->where('name', $name)->exists()) {
                continue;
            }

            $db->table('document_types')->insert([
                'name' => $name,
                'description' => $description,
                'slug' => str($name)->slug()->toString(),
                'source' => 'fornitore',
                'is_monitored' => $monitored,
                'duration' => $years,
                'duration_unit' => 'years',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $task = $db->table('tasks')->where('name', self::TASK_NAME)->first();
        $taskId = $task?->id ?? $db->table('tasks')->insertGetId([
            'name' => self::TASK_NAME,
            'description' => 'Documenti da acquisire da ogni fornitore che tratta dati personali per conto della società: contratto, nomina art. 28, sicurezza, sub-responsabili, trasferimenti extra SEE e continuità.',
            'taskable' => 'external_processor',
            'trigger_field' => 'is_active',
            'trigger_state' => 'equals',
            'trigger_value' => '1',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach (self::REQUIREMENTS as $index => [$typeName, $required, $phase]) {
            $typeId = $db->table('document_types')->where('name', $typeName)->whereNull('deleted_at')->value('id');

            if ($typeId === null || $db->table('document_requirements')->where('task_id', $taskId)->where('document_type_id', $typeId)->exists()) {
                continue;
            }

            $db->table('document_requirements')->insert([
                'task_id' => $taskId,
                'document_type_id' => $typeId,
                'is_required' => $required,
                'sort_order' => ($index + 1) * 10,
                'phase' => $phase,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void {}
};
