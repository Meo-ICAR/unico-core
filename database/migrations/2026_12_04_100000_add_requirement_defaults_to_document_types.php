<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Valori di default dei requisiti sul tipo documento, sovrascrivibili per task in `document_requirements`:
 *  - `document_types.expected_count`: quanti documenti distinti dello stesso tipo ci si aspetta (es. una Certificazione Unica per anno);
 *  - `document_types.request_to_issuer`: il documento si chiede all'ente emittente;
 *  - `document_types.client_roles`: ruoli del cliente nella pratica per cui il documento serve (nullo = tutti);
 *  - `document_requirements.expected_count`: numero atteso specifico del task (nullo = quello del tipo).
 */
return new class extends Migration
{
    public function getConnection()
    {
        return config('unico-core.connection');
    }

    public function up(): void
    {
        if (! Schema::hasColumn('document_types', 'expected_count')) {
            Schema::table('document_types', fn (Blueprint $table) => $table->unsignedTinyInteger('expected_count')->default(1)->after('is_versioned')->comment('Quanti documenti distinti di questo tipo ci si aspetta (es. uno per periodo); default di document_requirements.expected_count'));
        }

        if (! Schema::hasColumn('document_types', 'request_to_issuer')) {
            Schema::table('document_types', fn (Blueprint $table) => $table->boolean('request_to_issuer')->default(false)->after('expected_count')->comment('Il documento si richiede all\'ente emittente; default di document_requirements.request_to_issuer'));
        }

        if (! Schema::hasColumn('document_types', 'client_roles')) {
            Schema::table('document_types', fn (Blueprint $table) => $table->json('client_roles')->nullable()->after('request_to_issuer')->comment('Ruoli del cliente nella pratica per cui il documento serve (richiedente, coobbligato, garante); nullo = tutti'));
        }

        if (! Schema::hasColumn('document_requirements', 'expected_count')) {
            Schema::table('document_requirements', fn (Blueprint $table) => $table->unsignedTinyInteger('expected_count')->nullable()->after('is_required')->comment('Quanti documenti distinti di questo tipo servono per il task; nullo = document_types.expected_count'));
        }
    }

    public function down(): void
    {
        foreach (['document_requirements' => ['expected_count'], 'document_types' => ['client_roles', 'request_to_issuer', 'expected_count']] as $tableName => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($tableName, $column)) {
                    Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
    }
};
