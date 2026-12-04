<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The single place Farahna talks to Claude.
 *
 * Every feature asks for structured JSON through json(). When there is no key,
 * AI is switched off, the daily quota is spent, or the API fails, json() returns
 * null and the caller uses its rule-based fallback, so the site never breaks
 * because of AI.
 */
class AiClient
{
    private ?Client $client = null;

    public function enabled(): bool
    {
        return filter_var(config('services.anthropic.enabled'), FILTER_VALIDATE_BOOL)
            && filled(config('services.anthropic.key'));
    }

    public function model(): string
    {
        return (string) config('services.anthropic.model', 'claude-opus-5-5');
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

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: (string) config('services.anthropic.key'));
    }

    /** Usage and cost only; prompts and answers are never stored. */
    private function log(string $feature, array $context, array $usage, float $started, string $status): void
    {
        try {
            $cost = ($usage['in'] * (float) config('services.anthropic.price_input', 4.0)
                + $usage['out'] * (float) config('services.anthropic.price_output', 20.0)) / 1_000_000;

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
