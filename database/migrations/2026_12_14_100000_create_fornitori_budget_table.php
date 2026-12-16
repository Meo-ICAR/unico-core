<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Budget stimato di un produttore (`fornitoris`) per prodotto (`tipoprodotto`) e anno: una riga per produttore, prodotto e anno,
 * così si confrontano l'anno corrente e il prossimo.
 */
return new class extends Migration
{
    public function getConnection()
    {
        return config('unico-core.connection');
    }

    public function up(): void
    {
        if (Schema::hasTable('fornitori_budget')) {
            return;
        }

        Schema::create('fornitori_budget', function (Blueprint $table) {
            $table->id()->comment('Identificativo interno del budget');
            $table->unsignedBigInteger('fornitori_id')->comment('Produttore (fornitoris.id)');
            $table->unsignedBigInteger('tipoprodotto_id')->comment('Prodotto (tipoprodotto.id)');
            $table->unsignedSmallInteger('anno')->comment('Anno del budget');
            $table->decimal('importo', 14, 2)->default(0)->comment('Volume stimato (importo erogato previsto) in euro');
            $table->string('note')->nullable()->comment('Note sul budget');
            $table->timestamps();

            $table->unique(['fornitori_id', 'tipoprodotto_id', 'anno'], 'uq_fornitore_prodotto_anno');
            $table->index('tipoprodotto_id');
        });

        $this->commenta();
    }

    public function down(): void
    {
        Schema::dropIfExists('fornitori_budget');
    }

    private function commenta(): void
    {
        $this->getSchemaConnection()->statement("ALTER TABLE `fornitori_budget` COMMENT = 'Budget stimato per produttore, prodotto e anno'");
    }

    private function getSchemaConnection()
    {
        return Schema::connection($this->getConnection())->getConnection();
    }
};
