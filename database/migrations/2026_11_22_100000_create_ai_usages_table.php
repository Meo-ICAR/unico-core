<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro centrale dei consumi dell'AI (una riga per chiamata all'API, di qualunque app della suite): chi ha chiamato (`app`, `source`),
 * quale modello, quanti token e quanto è costata (`cost_usd`, null se del modello non si conosce il prezzo). Le chiamate fallite hanno
 * `status` = error e nessun costo. `subject_*` lega la chiamata a un record (di solito un documento), se c'è.
 */
return new class extends Migration
{
    public function getConnection()
    {
        return config('unico-core.connection');
    }

    public function up(): void
    {
        if (Schema::hasTable('ai_usages')) {
            return;
        }

        Schema::create('ai_usages', function (Blueprint $table) {
            $table->id()->comment('ID intero autoincrementante');
            $table->string('app', 60)->index()->comment('App che ha fatto la chiamata (nome dell\'applicazione)');
            $table->string('source', 80)->index()->comment('Routine: document-reader, email-classifier, neuron:ManualAssistantAgent...');
            $table->string('provider', 20)->default('anthropic')->comment('Fornitore dell\'AI');
            $table->string('model', 60)->nullable()->index()->comment('Modello usato');
            $table->unsignedInteger('input_tokens')->default(0)->comment('Token in ingresso');
            $table->unsignedInteger('output_tokens')->default(0)->comment('Token in uscita');
            $table->unsignedInteger('cache_read_tokens')->default(0)->comment('Token letti dalla cache del prompt');
            $table->unsignedInteger('cache_write_tokens')->default(0)->comment('Token scritti nella cache del prompt');
            $table->decimal('cost_usd', 12, 6)->nullable()->comment('Costo in dollari ai prezzi di unico-core.documents.ai.prices');
            $table->string('status', 10)->default('ok')->index()->comment('Esito della chiamata: ok o error');
            $table->unsignedSmallInteger('http_status')->nullable()->comment('Codice HTTP della risposta');
            $table->unsignedInteger('duration_ms')->nullable()->comment('Durata della chiamata in millisecondi');
            $table->string('subject_type', 60)->nullable()->comment('Tipo del record a cui si lega la chiamata (di solito un documento)');
            $table->string('subject_id', 40)->nullable()->comment('Id del record a cui si lega la chiamata');
            $table->index(['subject_type', 'subject_id']);
            $table->timestamp('created_at')->nullable()->index()->comment('Data e ora della chiamata');
            $table->comment('Registro centrale dei consumi dell\'AI: una riga per chiamata, di qualunque app della suite');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usages');
    }
};
