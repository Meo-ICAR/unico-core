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
            $table->id();
            $table->string('app', 60)->index()->comment('App che ha fatto la chiamata (nome dell\'applicazione)');
            $table->string('source', 80)->index()->comment('Routine: document-reader, email-classifier, neuron:ManualAssistantAgent...');
            $table->string('provider', 20)->default('anthropic');
            $table->string('model', 60)->nullable()->index();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->decimal('cost_usd', 12, 6)->nullable()->comment('Costo in dollari ai prezzi di unico-core.documents.ai.prices');
            $table->string('status', 10)->default('ok')->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usages');
    }
};
