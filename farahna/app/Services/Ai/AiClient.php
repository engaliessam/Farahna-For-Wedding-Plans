<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The single place Farahna talks to an AI model: Claude by default, or Google
 * Gemini when AI_PROVIDER=gemini (handy for free testing).
 *
 * Every feature asks for structured JSON through json(). When there is no key,
 * AI is switched off, the daily quota is spent, or the API fails, json() returns
 * null and the caller uses its rule-based fallback, so the site never breaks
 * because of AI.
 */
class AiClient
{
    private ?Client $client = null;

    public function provider(): string
    {
        return config('services.anthropic.provider') === 'gemini' ? 'gemini' : 'anthropic';
    }

    public function enabled(): bool
    {
        return filter_var(config('services.anthropic.enabled'), FILTER_VALIDATE_BOOL)
            && filled(config('services.'.$this->provider().'.key'));
    }

    public function model(): string
    {
        return $this->provider() === 'gemini'
            ? (string) config('services.gemini.model', 'gemini-3.8-flash')
            : (string) config('services.anthropic.model', 'claude-opus-5-5');
    }

    /**
     * Count one AI call against the caller's daily cap. Returns false when the
     * cap is reached (the caller then falls back without calling Claude).
     */
    public function consumeQuota(Request $request, string $bucket = 'guest'): bool
    {
        $user = $request->user();
        $limit = (int) config('services.anthropic.daily_limit_'.$bucket, 30);
        $actor = $user ? 'u'.$user->id : 'ip'.sha1((string) $request->ip());
        $key = 'ai-quota:'.now()->toDateString().':'.$bucket.':'.$actor;

        Cache::add($key, 0, now()->endOfDay());
        $used = (int) Cache::increment($key);

        return $used <= $limit;
    }

    /**
     * Ask Claude for JSON matching $schema. Returns the decoded array, or null
     * when AI is unavailable for any reason.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $schema  JSON schema (object, additionalProperties false)
     * @param  array{user_id?: int|null, vendor_id?: int|null}  $context
     */
    public function json(
        string $feature,
        string $system,
        array $messages,
        array $schema,
        int $maxTokens = 4000,
        string $effort = 'low',
        array $context = [],
    ): ?array {
        if (! $this->enabled() || $messages === []) {
            return null;
        }

        if ($this->provider() === 'gemini') {
            return $this->geminiJson($feature, $system, $messages, $schema, $maxTokens, $context);
        }

        $started = microtime(true);
        $usage = ['in' => 0, 'out' => 0];

        try {
            $response = $this->client()->beta->messages->create(
                model: $this->model(),
                maxTokens: $maxTokens,
                // The system prompt is fixed per feature, so it is cached.
                system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
                messages: $messages,
                outputConfig: [
                    'effort' => $effort,
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                // If the model declines on policy grounds, let the API retry on
                // its default fallback model inside the same call.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
                requestOptions: ['timeout' => (float) config('services.anthropic.timeout', 45), 'maxRetries' => 1],
            );

            $usage = [
                'in' => (int) ($response->usage->inputTokens ?? 0)
                    + (int) ($response->usage->cacheCreationInputTokens ?? 0)
                    + (int) ($response->usage->cacheReadInputTokens ?? 0),
                'out' => (int) ($response->usage->outputTokens ?? 0),
            ];

            if (in_array($response->stopReason, ['refusal', 'max_tokens'], true)) {
                $this->log($feature, $context, $usage, $started, 'stop_'.$response->stopReason);

                return null;
            }

            $text = '';
            foreach ($response->content as $block) {
                if ($block->type === 'text') {
                    $text .= $block->text;
                }
            }

            $data = json_decode($text, true);
            if (! is_array($data)) {
                $this->log($feature, $context, $usage, $started, 'bad_json');

                return null;
            }

            $this->log($feature, $context, $usage, $started, 'ok');

            return $data;
        } catch (APIException $exception) {
            Log::warning('AI call failed', ['feature' => $feature, 'error' => class_basename($exception), 'message' => $exception->getMessage()]);
            $this->log($feature, $context, $usage, $started, 'api_error');

            return null;
        } catch (Throwable $exception) {
            Log::warning('AI call crashed', ['feature' => $feature, 'error' => class_basename($exception), 'message' => $exception->getMessage()]);
            $this->log($feature, $context, $usage, $started, 'error');

            return null;
        }
    }

    /**
     * Gemini generateContent with a JSON schema. Same contract as json():
     * decoded array on success, null (and a fallback) on any problem.
     */
    private function geminiJson(string $feature, string $system, array $messages, array $schema, int $maxTokens, array $context): ?array
    {
        $started = microtime(true);
        $usage = ['in' => 0, 'out' => 0];

        try {
            $response = Http::withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->acceptJson()
                ->timeout((int) config('services.anthropic.timeout', 45))
                ->retry(2, 500, fn ($e) => $e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [429, 500, 503], true), throw: false)
                ->post(rtrim((string) config('services.gemini.endpoint'), '/').'/'.$this->model().':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => array_map(fn ($m) => [
                        'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                        'parts' => [['text' => (string) $m['content']]],
                    ], $messages),
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseJsonSchema' => $schema,
                        // Gemini counts its own thinking against this cap, so leave room.
                        'maxOutputTokens' => max($maxTokens * 2, 8192),
                    ],
                ]);

            $usage = [
                'in' => (int) $response->json('usageMetadata.promptTokenCount', 0),
                'out' => (int) $response->json('usageMetadata.candidatesTokenCount', 0) + (int) $response->json('usageMetadata.thoughtsTokenCount', 0),
            ];

            if (! $response->successful()) {
                Log::warning('Gemini call failed', ['feature' => $feature, 'status' => $response->status(), 'message' => $response->json('error.message')]);
                $this->log($feature, $context, $usage, $started, 'api_error');

                return null;
            }

            $finish = (string) $response->json('candidates.0.finishReason', '');
            if ($finish !== 'STOP') {
                $this->log($feature, $context, $usage, $started, 'stop_'.strtolower($finish ?: 'blocked'));

                return null;
            }

            $text = collect($response->json('candidates.0.content.parts', []))
                ->reject(fn ($part) => ! empty($part['thought']))
                ->pluck('text')->implode('');
            $data = json_decode($text, true);
            if (! is_array($data)) {
                $this->log($feature, $context, $usage, $started, 'bad_json');

                return null;
            }

            $this->log($feature, $context, $usage, $started, 'ok');

            return $data;
        } catch (Throwable $exception) {
            Log::warning('Gemini call crashed', ['feature' => $feature, 'error' => class_basename($exception), 'message' => $exception->getMessage()]);
            $this->log($feature, $context, $usage, $started, 'error');

            return null;
        }
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: (string) config('services.anthropic.key'));
    }

    /** Usage and cost only; prompts and answers are never stored. */
    private function log(string $feature, array $context, array $usage, float $started, string $status): void
    {
        try {
            $prices = 'services.'.$this->provider();
            $cost = ($usage['in'] * (float) config($prices.'.price_input', 0)
                + $usage['out'] * (float) config($prices.'.price_output', 0)) / 1_000_000;

            DB::table('ai_usage_logs')->insert([
                'feature' => $feature,
                'user_id' => $context['user_id'] ?? null,
                'vendor_id' => $context['vendor_id'] ?? null,
                'model' => $this->model(),
                'input_tokens' => $usage['in'],
                'output_tokens' => $usage['out'],
                'cost_usd' => round($cost, 6),
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'status' => $status,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Logging must never break the feature (e.g. table not migrated yet).
        }
    }
}
