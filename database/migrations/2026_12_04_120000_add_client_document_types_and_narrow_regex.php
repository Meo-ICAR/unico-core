<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tipi documento ricorrenti nei fascicoli dei clienti (MediaAiSync) che non avevano un tipo, con la regex sul nome file
 * (creati per nome, se non esistono già), e due regex ristrette perché non confondano tipi diversi:
 *  - «Progetto di bilancio» vale solo per il progetto, non per ogni bilancio;
 *  - «Documentazione risparmi» non prende più le polizze assicurative (hanno il loro tipo).
 */
return new class extends Migration
{
    /** @var array<string, array{regex: string, slug: string}> */
    private const NEW_TYPES = [
        'Ricerca documenti rubati o smarriti (Crimnet)' => ['regex' => '/crim.?net|rubati|smarriti/i', 'slug' => 'ricerca-documenti-rubati-o-smarriti-crimnet'],
        'Report Cerved (Light Report)' => ['regex' => '/cerved|light.?report/i', 'slug' => 'report-cerved-light-report'],
        'Simulazione finanziamento' => ['regex' => '/(?!)/', 'slug' => 'simulazione-finanziamento'],
        'Relazione accompagnatoria' => ['regex' => '/relazione.?accompagnatoria/i', 'slug' => 'relazione-accompagnatoria'],
        'Piano di ammortamento' => ['regex' => '/piano.?(di.?)?ammortamento/i', 'slug' => 'piano-di-ammortamento'],
        'Tessera elettorale' => ['regex' => '/tessera.?elettorale/i', 'slug' => 'tessera-elettorale'],
        'Documentazione precontrattuale Races' => ['regex' => '/prefin|(?<![a-z])pre.?races|preco.?races/i', 'slug' => 'documentazione-precontrattuale-races'],
    ];

    /** @var array<string, string> */
    private const NARROWED = [
        'Progetto di bilancio' => '/progetto.*bilancio/i',
        'Documentazione risparmi (polizze, libretti postali, titoli, buoni)' => '/risparmi|libretti|titoli|buoni/i',
    ];

    public function getConnection()
    {
        return config('unico-core.connection');
    }

    public function up(): void
    {
        $types = DB::connection($this->getConnection())->table('document_types');

        foreach (self::NEW_TYPES as $name => $type) {
            if ((clone $types)->where('name', $name)->exists()) {
                continue;
            }

            (clone $types)->insert([
                'name' => $name,
                'slug' => $type['slug'],
                'regex' => $type['regex'],
                'source' => 'cliente',
                'nature' => 'incoming',
                'client_scope' => 'persona_fisica',
                'is_person' => true,
                'priority' => 0,
                'min_confidence' => 70,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (self::NARROWED as $name => $regex) {
            (clone $types)->whereNull('deleted_at')->where('name', $name)->update(['regex' => $regex, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // I tipi creati possono avere già dei documenti: non si eliminano.
    }
};
