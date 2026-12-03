<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Iscrizione IVASS dei dipendenti (come per i produttori): data di iscrizione, sezione RUI e data di cancellazione.
 * Il numero resta in `ivass`, già presente.
 */
return new class extends Migration
{
    public function getConnection()
    {
        return config('unico-core.connection');
    }

    public function up(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'ivass_at')) {
                $table->date('ivass_at')->nullable()->comment('Data di iscrizione IVASS');
            }
            if (! Schema::hasColumn('employees', 'ivass_section')) {
                $table->string('ivass_section', 5)->nullable()->comment('Sezione RUI IVASS (A-E)');
            }
            if (! Schema::hasColumn('employees', 'ivass_dismissed_at')) {
                $table->date('ivass_dismissed_at')->nullable()->comment('Data di cancellazione IVASS');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            foreach (['ivass_at', 'ivass_section', 'ivass_dismissed_at'] as $column) {
                if (Schema::hasColumn('employees', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
