<?php

namespace Unico\Core\Documents;

/**
 * Lettura senza AI dei documenti a formato fisso (testo uguale a ogni emissione): ricevuta inEnasarco, certificato di residenza ANPR,
 * Basic Note di Cerved. Si applica al testo di un PDF (markitdown o pdftotext, non all'OCR). Restituisce i campi del profilo
 * (stessi nomi di quelli letti dall'AI) solo se i dati chiave ci sono tutti; altrimenti null e si passa all'AI.
 */
class LocalDocumentParsers
{
    /** @return array<string, string|bool>|null */
    public static function parse(string $kind, string $text): ?array
    {
        // I PDF hanno spazi unificatori (U+00A0) e spazi doppi: si normalizzano prima di cercare.
        $text = (string) preg_replace('/[ \t]+/u', ' ', str_replace("\u{00A0}", ' ', $text));

        return match ($kind) {
            'enasarco' => self::enasarco($text),
            'certificato_residenza' => self::residenza($text),
            'visura_impresa' => self::basicNote($text),
            default => null,
        };
    }

    private static function enasarco(string $t): ?array
    {
        if (! str_contains($t, 'inEnasarco') || ! preg_match('/Cod\. fisc\. mandatario\s+([A-Z0-9]{16})/', $t, $cf)) {
            return null;
        }

        $fields = [
            'legible' => true, 'surname' => '', 'name' => self::one('/Mandatario\s+(.+?)\s+\(\d+\)/', $t), 'fiscal_code' => $cf[1],
            'principal' => self::one('/Mandante\s+(.+?)\s+\(\d+\)/', $t), 'principal_tax_code' => self::one('/Cod\. fisc\. mandante\s+(\d{11})/', $t),
            'mandate_kind' => self::one('/contratto di tipo\s+([A-Z]+)/', $t), 'start_date' => self::one('/Data inizio contratto\s+(\d{2}\/\d{2}\/\d{4})/', $t),
            'mandate_id' => self::one('/Identificativo mandato\s+(\d+)/', $t), 'protocol' => self::one('/Protocollo\s+([A-Z0-9]{8,})/', $t),
            'operation_date' => self::one('/Data operazione\s+(\d{2}\/\d{2}\/\d{4})/', $t), 'notes' => '',
        ];

        return $fields['mandate_kind'] !== '' && $fields['protocol'] !== '' && $fields['operation_date'] !== '' ? $fields : null;
    }

    private static function residenza(string $t): ?array
    {
        if (! str_contains($t, 'Certificato di Residenza') || ! str_contains($t, 'ANAGRAFE NAZIONALE DELLA POPOLAZIONE RESIDENTE')) {
            return null;
        }

        $street = self::one('/Risulta iscritto all.indirizzo:\s*\R\s*(.+)/u', $t);
        $city = self::one('/Comune\s+(.+?)\s+\(\w{2}\)\./u', $t);
        $province = self::one('/Comune\s+.+?\s+\((\w{2})\)\./u', $t);
        $cf = self::one('/\(C\.F\.\s*([A-Z0-9]{16})\)/', $t);

        if ($street === '' || $city === '' || $cf === '') {
            return null;
        }

        return [
            'legible' => true, 'surname' => self::one('/Cognome\s+(.+)/u', $t), 'name' => self::one('/^Nome\s+(.+)/mu', $t), 'fiscal_code' => $cf,
            'street' => trim(preg_replace('/\s+N\.\s*(?=\d)/u', ' ', $street) ?? $street), 'city' => $city, 'province' => $province, 'zip' => '',
            'issue_date' => self::one('/^Data\s+(\d{2}\/\d{2}\/\d{4})/mu', $t), 'notes' => '',
        ];
    }

    private static function basicNote(string $t): ?array
    {
        if (! str_contains($t, 'BASIC NOTE') || ! str_contains($t, 'Cerved')) {
            return null;
        }

        $cf = self::one('/CODICE FISCALE\s+([A-Z0-9]{16}|\d{11})/', $t);
        $vat = self::one('/P\.IVA\s+(\d{11})/', $t);
        $name = self::one('/Denominazione\s+Forma giuridica\s+(.+)/u', $t);

        if ($cf === '' || $vat === '' || $name === '') {
            return null;
        }

        $founded = [];
        preg_match('/Data costituzione\s+Data inizio attivit\S*\s+(\d{2}\/\d{2}\/\d{4})\s+(\d{2}\/\d{2}\/\d{4})/u', $t, $founded);

        return [
            'legible' => true, 'surname' => '', 'name' => '', 'fiscal_code' => $cf, 'business_name' => $name, 'vat_number' => $vat,
            'legal_form' => self::one('/NATURA GIURIDICA\s+(.+)/u', $t), 'status' => self::one('/Situazione impresa\s+(\S+)/u', $t),
            'ateco' => self::one('/(\d{2}\.\d{2}\.\d{2} - .+?)(?: - Principale)?\s*$/mu', $t), 'rea' => self::one('/Numero Rea \/ registrata il\s+([A-Z]{2}\d+)/u', $t),
            'pec' => self::one('/EMAIL CERT\s*IFICATA\s+(\S+@\S+)/u', $t), 'address' => self::one('/Sede legale\s+(.+? \(\w{2}\))/u', $t),
            'founded_date' => $founded[1] ?? '', 'report_date' => self::one('/DATA EVASIONE\s+(\d{2}\/\d{2}\/\d{4})/', $t),
            'negative_events' => self::one('/Eventi negativi su azienda\s+(\S+)/u', $t), 'notes' => '',
        ];
    }

    private static function one(string $pattern, string $text): string
    {
        return preg_match($pattern, $text, $m) ? trim($m[1]) : '';
    }
}
