<?php

namespace Unico\Core\Ai\Neuron;

use Generator;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\Providers\Anthropic\Anthropic;
use Throwable;
use Unico\Core\Ai\AiUsageRecorder;

/**
 * Provider Anthropic di NeuronAI che scrive nel registro centrale i token e il costo di ogni chiamata (anche i giri di tool use).
 * Si usa al posto di `NeuronAI\Providers\Anthropic\Anthropic`, con in più `usageSource` (es. «neuron:ManualAssistantAgent»).
 * Richiede il pacchetto neuron-core nell'app.
 */
class RecordingAnthropic extends Anthropic
{
    public function __construct(
        string $key,
        string $model,
        string $version = '2023-06-01',
        int $max_tokens = 8192,
        array $parameters = [],
        ?HttpClientInterface $httpClient = null,
        protected string $usageSource = 'neuron',
    ) {
        parent::__construct($key, $model, $version, $max_tokens, $parameters, $httpClient);

        // Chiave utente senza workspace: serve anche l'intestazione con l'ID dell'area di lavoro (ANTHROPIC_WORKSPACE_ID).
        if (filled($workspace = config('unico-core.documents.ai.workspace_id'))) {
            $this->httpClient = $this->httpClient->withHeaders(['anthropic-workspace-id' => (string) $workspace]);
        }
    }

    public function chat(Message ...$messages): Message
    {
        $started = microtime(true);

        try {
            $reply = parent::chat(...$messages);
        } catch (Throwable $e) {
            AiUsageRecorder::record($this->usageSource, $this->model, [], 'error', null, $this->ms($started));

            throw $e;
        }

        $this->recordReply($reply, $started);

        return $reply;
    }

    public function stream(Message ...$messages): Generator
    {
        $started = microtime(true);

        try {
            $reply = yield from parent::stream(...$messages);
        } catch (Throwable $e) {
            AiUsageRecorder::record($this->usageSource, $this->model, [], 'error', null, $this->ms($started));

            throw $e;
        }

        if ($reply instanceof Message) {
            $this->recordReply($reply, $started);
        }

        return $reply;
    }

    private function recordReply(Message $reply, float $started): void
    {
        $usage = $reply->getUsage();

        AiUsageRecorder::record($this->usageSource, $this->model, [
            'input_tokens' => (int) ($usage?->inputTokens ?? 0),
            'output_tokens' => (int) ($usage?->outputTokens ?? 0),
            'cache_read_tokens' => (int) ($usage?->cachedInputTokens ?? 0),
        ], 'ok', 200, $this->ms($started));
    }

    private function ms(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
