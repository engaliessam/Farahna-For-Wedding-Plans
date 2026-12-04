<?php

namespace Tests\Feature;

use App\Services\Ai\AiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** AI_PROVIDER=gemini routes structured JSON calls to Gemini generateContent. */
class AiGeminiProviderTest extends TestCase
{
    use RefreshDatabase;

    private array $schema = ['type' => 'object', 'properties' => ['reply' => ['type' => 'string']], 'required' => ['reply'], 'additionalProperties' => false];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.anthropic.provider' => 'gemini',
            'services.anthropic.enabled' => true,
            'services.anthropic.key' => null,
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.8-flash',
            'services.gemini.fallback_models' => '',
        ]);
    }

    public function test_gemini_returns_decoded_json_and_maps_roles(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"reply":"أهلاً"}']]]]],
            'usageMetadata' => ['promptTokenCount' => 50, 'candidatesTokenCount' => 10],
        ])]);

        $ai = app(AiClient::class);
        $this->assertTrue($ai->enabled());
        $this->getJson('/api/v1/ai/status')->assertJsonPath('data.enabled', true);

        $data = $ai->json('planner', 'You are a planner.', [
            ['role' => 'user', 'content' => 'hi'], ['role' => 'assistant', 'content' => 'hello'], ['role' => 'user', 'content' => 'budget?'],
        ], $this->schema);

        $this->assertSame(['reply' => 'أهلاً'], $data);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/gemini-3.8-flash:generateContent')
            && $r->hasHeader('x-goog-api-key', 'test-gemini-key')
            && $r['systemInstruction']['parts'][0]['text'] === 'You are a planner.'
            && $r['contents'][1]['role'] === 'model'
            && $r['generationConfig']['responseMimeType'] === 'application/json'
            && $r['generationConfig']['responseJsonSchema'] === $this->schema);
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'planner', 'model' => 'gemini-3.8-flash', 'status' => 'ok', 'input_tokens' => 50]);
    }

    public function test_errors_and_blocked_answers_fall_back_to_null(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'bad schema']], 400)
            ->push(['candidates' => [['finishReason' => 'SAFETY']]])
            ->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'not json']]]]]])]);

        $ai = app(AiClient::class);
        foreach (['api_error', 'stop_safety', 'bad_json'] as $status) {
            $this->assertNull($ai->json('listing', 'sys', [['role' => 'user', 'content' => 'x']], $this->schema));
            $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'listing', 'status' => $status]);
        }
    }

    public function test_busy_model_hands_over_to_the_next_one(): void
    {
        config(['services.gemini.fallback_models' => 'gemini-3.5-flash-lite']);
        Http::fake([
            '*gemini-3.8-flash:generateContent' => Http::response(['error' => ['message' => 'high demand']], 503),
            '*gemini-3.5-flash-lite:generateContent' => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"reply":"ok"}']]]]]]),
        ]);

        $this->assertSame(['reply' => 'ok'], app(AiClient::class)->json('planner', 'sys', [['role' => 'user', 'content' => 'x']], $this->schema));
        $this->assertDatabaseHas('ai_usage_logs', ['model' => 'gemini-3.8-flash', 'status' => 'busy_503']);
        $this->assertDatabaseHas('ai_usage_logs', ['model' => 'gemini-3.5-flash-lite', 'status' => 'ok']);
    }

    public function test_gemini_without_key_is_off_and_planner_still_works(): void
    {
        config(['services.gemini.key' => null]);
        Http::fake();
        $this->assertFalse(app(AiClient::class)->enabled());
        $this->postJson('/api/v1/ai/budget', ['budget' => 200000])->assertOk();
        Http::assertNothingSent();
    }
}
