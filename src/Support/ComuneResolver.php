<?php

namespace Unico\Core\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Provincia (nome e sigla) e regione di un comune, per completare gli indirizzi letti dai documenti.
 * Fonti, in ordine: tabella ISTAT `comunes` (database `unicodb`, `unico-core.comuni.istat_table`), `comuni` del core (sigla) e, per la sigla,
 * l'elenco delle province italiane (nome e regione). Mai inventare: se il comune non c'è, restano vuoti i campi che non si conoscono.
 */
class ComuneResolver
{
    /** sigla => [provincia, regione] */
    private const PROVINCE = [
        'AG' => ['Agrigento', 'Sicilia'], 'AL' => ['Alessandria', 'Piemonte'], 'AN' => ['Ancona', 'Marche'], 'AO' => ['Aosta', "Valle d'Aosta"],
        'AR' => ['Arezzo', 'Toscana'], 'AP' => ['Ascoli Piceno', 'Marche'], 'AT' => ['Asti', 'Piemonte'], 'AV' => ['Avellino', 'Campania'],
        'BA' => ['Bari', 'Puglia'], 'BT' => ['Barletta-Andria-Trani', 'Puglia'], 'BL' => ['Belluno', 'Veneto'], 'BN' => ['Benevento', 'Campania'],
        'BG' => ['Bergamo', 'Lombardia'], 'BI' => ['Biella', 'Piemonte'], 'BO' => ['Bologna', 'Emilia-Romagna'], 'BZ' => ['Bolzano', 'Trentino-Alto Adige'],
        'BS' => ['Brescia', 'Lombardia'], 'BR' => ['Brindisi', 'Puglia'], 'CA' => ['Cagliari', 'Sardegna'], 'CL' => ['Caltanissetta', 'Sicilia'],
        'CB' => ['Campobasso', 'Molise'], 'CE' => ['Caserta', 'Campania'], 'CT' => ['Catania', 'Sicilia'], 'CZ' => ['Catanzaro', 'Calabria'],
        'CH' => ['Chieti', 'Abruzzo'], 'CO' => ['Como', 'Lombardia'], 'CS' => ['Cosenza', 'Calabria'], 'CR' => ['Cremona', 'Lombardia'],
        'KR' => ['Crotone', 'Calabria'], 'CN' => ['Cuneo', 'Piemonte'], 'EN' => ['Enna', 'Sicilia'], 'FM' => ['Fermo', 'Marche'],
        'FE' => ['Ferrara', 'Emilia-Romagna'], 'FI' => ['Firenze', 'Toscana'], 'FG' => ['Foggia', 'Puglia'], 'FC' => ['Forlì-Cesena', 'Emilia-Romagna'],
        'FR' => ['Frosinone', 'Lazio'], 'GE' => ['Genova', 'Liguria'], 'GO' => ['Gorizia', 'Friuli-Venezia Giulia'], 'GR' => ['Grosseto', 'Toscana'],
        'IM' => ['Imperia', 'Liguria'], 'IS' => ['Isernia', 'Molise'], 'SP' => ['La Spezia', 'Liguria'], 'AQ' => ["L'Aquila", 'Abruzzo'],
        'LT' => ['Latina', 'Lazio'], 'LE' => ['Lecce', 'Puglia'], 'LC' => ['Lecco', 'Lombardia'], 'LI' => ['Livorno', 'Toscana'],
        'LO' => ['Lodi', 'Lombardia'], 'LU' => ['Lucca', 'Toscana'], 'MC' => ['Macerata', 'Marche'], 'MN' => ['Mantova', 'Lombardia'],
        'MS' => ['Massa-Carrara', 'Toscana'], 'MT' => ['Matera', 'Basilicata'], 'ME' => ['Messina', 'Sicilia'], 'MI' => ['Milano', 'Lombardia'],
        'MO' => ['Modena', 'Emilia-Romagna'], 'MB' => ['Monza e della Brianza', 'Lombardia'], 'NA' => ['Napoli', 'Campania'], 'NO' => ['Novara', 'Piemonte'],
        'NU' => ['Nuoro', 'Sardegna'], 'OR' => ['Oristano', 'Sardegna'], 'PD' => ['Padova', 'Veneto'], 'PA' => ['Palermo', 'Sicilia'],
        'PR' => ['Parma', 'Emilia-Romagna'], 'PV' => ['Pavia', 'Lombardia'], 'PG' => ['Perugia', 'Umbria'], 'PU' => ['Pesaro e Urbino', 'Marche'],
        'PE' => ['Pescara', 'Abruzzo'], 'PC' => ['Piacenza', 'Emilia-Romagna'], 'PI' => ['Pisa', 'Toscana'], 'PT' => ['Pistoia', 'Toscana'],
        'PN' => ['Pordenone', 'Friuli-Venezia Giulia'], 'PZ' => ['Potenza', 'Basilicata'], 'PO' => ['Prato', 'Toscana'], 'RG' => ['Ragusa', 'Sicilia'],
        'RA' => ['Ravenna', 'Emilia-Romagna'], 'RC' => ['Reggio Calabria', 'Calabria'], 'RE' => ["Reggio nell'Emilia", 'Emilia-Romagna'], 'RI' => ['Rieti', 'Lazio'],
        'RN' => ['Rimini', 'Emilia-Romagna'], 'RM' => ['Roma', 'Lazio'], 'RO' => ['Rovigo', 'Veneto'], 'SA' => ['Salerno', 'Campania'],
        'SS' => ['Sassari', 'Sardegna'], 'SV' => ['Savona', 'Liguria'], 'SI' => ['Siena', 'Toscana'], 'SR' => ['Siracusa', 'Sicilia'],
        'SO' => ['Sondrio', 'Lombardia'], 'SU' => ['Sud Sardegna', 'Sardegna'], 'TA' => ['Taranto', 'Puglia'], 'TE' => ['Teramo', 'Abruzzo'],
        'TR' => ['Terni', 'Umbria'], 'TO' => ['Torino', 'Piemonte'], 'TP' => ['Trapani', 'Sicilia'], 'TN' => ['Trento', 'Trentino-Alto Adige'],
        'TV' => ['Treviso', 'Veneto'], 'TS' => ['Trieste', 'Friuli-Venezia Giulia'], 'UD' => ['Udine', 'Friuli-Venezia Giulia'], 'VA' => ['Varese', 'Lombardia'],
        'VE' => ['Venezia', 'Veneto'], 'VB' => ['Verbano-Cusio-Ossola', 'Piemonte'], 'VC' => ['Vercelli', 'Piemonte'], 'VR' => ['Verona', 'Veneto'],
        'VV' => ['Vibo Valentia', 'Calabria'], 'VI' => ['Vicenza', 'Veneto'], 'VT' => ['Viterbo', 'Lazio'],
    ];

    /** @return array{sigla: ?string, province: ?string, region: ?string} */
    public function resolve(?string $city, ?string $sigla = null): array
    {
        $city = trim((string) $city);
        $sigla = $sigla === null || trim($sigla) === '' ? null : strtoupper(trim($sigla));
        $province = $region = null;

        if ($city !== '') {
            // Tabella ISTAT (unicodb.comunes): nome della provincia e regione ufficiali.
            $istat = $this->istat($city, $sigla);

            if ($istat !== null) {
                $sigla ??= $istat->sigla_automobilistica ?: null;
                $province = $istat->denominazione_unita_territoriale ?: null;
                $region = $istat->denominazione_regione ?: null;
            }

            // Comuni del core: la sigla della provincia.
            $sigla ??= $this->core($city);
        }

        if ($sigla !== null && isset(self::PROVINCE[$sigla])) {
            $province ??= self::PROVINCE[$sigla][0];
            $region ??= self::PROVINCE[$sigla][1];
        }

        return ['sigla' => $sigla, 'province' => $province, 'region' => $region];
    }

    private function istat(string $city, ?string $sigla): ?object
    {
        try {
            $query = DB::connection(config('unico-core.connection'))
                ->table((string) config('unico-core.comuni.istat_table', 'unicodb.comunes'))
                ->where('denominazione_italiano', $city)->orWhere('denominazione', $city);

            if ($sigla !== null) {
                $query = DB::connection(config('unico-core.connection'))->table((string) config('unico-core.comuni.istat_table', 'unicodb.comunes'))
                    ->where(fn ($q) => $q->where('denominazione_italiano', $city)->orWhere('denominazione', $city))->where('sigla_automobilistica', $sigla);
            }

            return $query->first();
        } catch (Throwable) {
            return null;
        }
    }

    private function core(string $city): ?string
    {
        try {
            $rows = DB::connection(config('unico-core.connection'))->table('comuni')->where('name', $city)->pluck('province')->unique();

            return $rows->count() === 1 ? (string) $rows->first() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
