<?php

namespace Unico\Core\Console;

use Illuminate\Console\Command;
use Unico\Core\Models\AiUsage;

class AiUsageCommand extends Command
{
    protected $signature = 'unico-core:ai-usage
                            {--from= : Data di inizio (Y-m-d), default 7 giorni fa}
                            {--to= : Data di fine inclusa (Y-m-d)}
                            {--app= : Solo questa app}
                            {--by=day : Raggruppa per day, app, source o model}';

    protected $description = 'Consumo dell\'AI di tutte le app della suite (registro ai_usages): chiamate, token e costo in dollari';

    public function handle(): int
    {
        $from = (string) ($this->option('from') ?: now()->subDays(7)->toDateString());
        $by = (string) $this->option('by');

        $query = AiUsage::query()->where('created_at', '>=', $from.' 00:00:00')
            ->when($this->option('to'), fn ($q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($this->option('app'), fn ($q, $app) => $q->where('app', $app));

        $rows = [];

        foreach ($query->orderBy('created_at')->get() as $u) {
            $key = match ($by) {
                'app' => $u->app,
                'source' => $u->app.' / '.$u->source,
                'model' => (string) $u->model,
                default => $u->created_at?->toDateString().' / '.$u->app,
            };
            $row = &$rows[$key];
            $row ??= ['ok' => 0, 'errori' => 0, 'in' => 0, 'out' => 0, 'usd' => 0.0, 'senza_prezzo' => 0];
            $u->status === 'ok' ? $row['ok']++ : $row['errori']++;
            $row['in'] += $u->input_tokens;
            $row['out'] += $u->output_tokens;
            $row['usd'] += (float) $u->cost_usd;
            $row['senza_prezzo'] += ($u->status === 'ok' && $u->cost_usd === null) ? 1 : 0;
            unset($row);
        }

        ksort($rows);
        $total = 0.0;
        $table = [];

        foreach ($rows as $key => $r) {
            $table[] = [$key, $r['ok'], $r['errori'], $r['in'], $r['out'], number_format($r['usd'], 4), $r['senza_prezzo'] ?: ''];
            $total += $r['usd'];
        }

        $this->table(['raggruppo', 'chiamate ok', 'errori', 'token in', 'token out', 'USD', 'senza prezzo'], $table);
        $this->info('Totale dal '.$from.': '.number_format($total, 4).' USD');

        return self::SUCCESS;
    }
}
