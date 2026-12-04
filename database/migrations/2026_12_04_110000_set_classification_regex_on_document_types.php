<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Regex sul nome file (`document_types.regex`) per i tipi dei documenti del cliente (buste paga, CU, cedolini, contratti, polizze, ecc.),
 * usate dalla classificazione senza AI. Si riconosce il tipo per nome; chi non esiste si salta. Idempotente: riscrive sempre
 * la stessa regex. Il tipo «Busta Paga / CU» (storico) perde la regex perché si sovrapponeva ai tre tipi specifici.
 */
return new class extends Migration
{
    /** @var array<string, string|null> */
    private const REGEX = [
        'Busta paga' => '/busta.?paga|buste.?paga|(?<![a-z])bp(?![a-z])|cedolin[oi](?!.*pension)/i',
        'Certificazione Unica (CU)' => '/(?<![a-z])cu(?![a-z])|(?<![a-z])cud(?![a-z])|certificazione.?unica/i',
        'Cedolino Pensione' => '/pension|cedolino.*inps/i',
        'Busta Paga / CU' => null,
        'Modello 730 / Redditi' => '/(?<![a-z])730(?![a-z])|modello.?redditi|dichiarazione.*redditi|\bunico\b/i',
        'Certificato di stipendio e quota cedibile' => '/certificato.*stipendio|quota.?ced|\bqsst/i',
        'Comunicazione Quota Cedibile INPS' => '/cedibilit|quota.*inps|inps.*quota/i',
        'Estratto Conto INPS' => '/estratto.*(inps|contributiv)|inps.*estratto/i',
        'Estratto Conto Bancario' => '/^(?!.*(trimestral|inps|contributiv)).*estratt\w*.*conto/i',
        'Estratto conto trimestrale' => '/trimestral/i',
        'Benestare del datore di lavoro o ente' => '/benestare|att.?ben|attobend/i',
        'Notifica al datore di lavoro' => '/notifica/i',
        'Contabile di liquidazione' => '/contabile|ricevuta.*bonifico|bonifico/i',
        'Richiesta Conteggio Estintivo' => '/^(?!.*conto.*estintivo).*(conteggi?o?.*estintiv|conto.?est|richiesta.*conteggio|\bconteggio\b)/i',
        'Quantificazione TFS/TFR' => '/(?<![a-z])tfs(?![a-z])|(?<![a-z])tfr(?![a-z])|quantificazione/i',
        'Preliminare di compravendita' => '/preliminare|compromesso/i',
        'Perizia immobiliare' => '/perizia/i',
        'Atto di provenienza' => '/atto.?di.?provenienza|provenienza/i',
        'Polizza assicurativa' => '/^(?!.*((?<![a-z])rc(?![a-z])|responsabilit)).*(certpol|polizz(?!e.*risparm))/i',
        'Informazioni europee di base sul credito (SECCI)' => '/(?<![a-z])secci(?![a-z])|informazioni europee|iebcc/i',
        'Contratto di lavoro' => '/contratto.*lavoro|assunzione/i',
        'Passaporto' => '/passaporto/i',
        'Tessera Ministeriale' => '/tessera.*ministeriale/i',
        'Richiesta mutuo' => '/richiesta ?mutuo|domanda.*mutuo/i',
        'Contratto di finanziamento' => '/(?<![a-z])ctrq?(?![a-z])|contratt\w*.*(finanziament|prestit|mutuo|quinto|cqs|cqp)|(finanziament|prestit|mutuo).*contratt/i',
        'Contratto fornitore' => '/^(?!.*(fornitura\s+lead|finanziament|prestit|mutuo|quinto|(?<![a-z])ctrq?(?![a-z]))).*(contratt|fornitura|servizi esternalizzati)/i',
        'Contratto utenza' => '/utenza|(?<![a-z])luce(?![a-z])|(?<![a-z])gas(?![a-z])|bolletta/i',
        'Preventivo fornitore' => '/preventiv/i',
    ];

    public function getConnection()
    {
        return config('unico-core.connection');
    }

    public function up(): void
    {
        foreach (self::REGEX as $name => $regex) {
            if ($regex !== null && @preg_match($regex, '') === false) {
                throw new RuntimeException("Regex non valida per «{$name}»: {$regex}");
            }

            DB::connection($this->getConnection())->table('document_types')->whereNull('deleted_at')->where('name', $name)->update(['regex' => $regex, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // La regex precedente non si ricostruisce: i tipi tornano a quello che l'amministratore imposta a mano.
    }
};
