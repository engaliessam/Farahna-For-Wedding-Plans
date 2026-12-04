<?php

namespace Tests\Feature;

use App\Models\Inquiry;
use App\Models\Review;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\BusinessModelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** AI features must work end to end without an API key (rule-based fallbacks). */
class AiFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => null]);
        $this->seed(BusinessModelSeeder::class);
    }

    public function test_status_reports_ai_off_without_key(): void
    {
        $this->getJson('/api/v1/ai/status')->assertOk()->assertJsonPath('data.enabled', false);
    }

    public function test_planner_parses_arabic_brief_and_returns_real_shortlist(): void
    {
        $response = $this->postJson('/api/v1/ai/planner', [
            'messages' => [
                ['role' => 'assistant', 'content' => 'أهلاً!'],
                ['role' => 'user', 'content' => 'ميزانيتنا ٤٠٠ ألف و ٢٥٠ معزوم في المشاية'],
            ],
            'brief' => [],
            'locale' => 'ar',
        ])->assertOk();

        $response->assertJsonPath('data.ai', false)
            ->assertJsonPath('data.brief.budget', 400000)
            ->assertJsonPath('data.brief.guests', 250)
            ->assertJsonPath('data.missing', ['wedding_date']);

        $this->assertSame(400000, collect($response->json('data.breakdown'))->sum('amount'));
        $names = collect($response->json('data.shortlist'))->flatMap(fn ($group) => collect($group['vendors'])->pluck('slug'));
        $this->assertTrue($names->every(fn ($slug) => Vendor::where('slug', $slug)->exists()));
        $this->assertStringContainsString('الفرح', $response->json('data.reply'));
    }

    public function test_budget_split_sums_to_total_and_respects_categories(): void
    {
        $data = $this->postJson('/api/v1/ai/budget', ['budget' => 250000, 'guests' => 150, 'categories' => ['hall', 'makeup']])
            ->assertOk()->json('data');

        $this->assertSame(250000, collect($data['breakdown'])->sum('amount'));
        $this->assertSame(['hall', 'makeup', 'other'], collect($data['breakdown'])->pluck('category')->all());
        $this->postJson('/api/v1/ai/budget', ['budget' => 5])->assertUnprocessable();
    }

    public function test_timeline_includes_katb_and_henna_and_is_sorted(): void
    {
        $wedding = now()->addMonths(8)->toDateString();
        $tasks = collect($this->postJson('/api/v1/ai/timeline', ['wedding_date' => $wedding, 'katb_date' => now()->addMonths(6)->toDateString()])
            ->assertOk()->json('data.tasks'));

        $this->assertTrue($tasks->contains('key', 'katb_mazoun'));
        $this->assertTrue($tasks->contains('key', 'henna_day'));
        $this->assertSame($tasks->pluck('due_date')->sort()->values()->all(), $tasks->pluck('due_date')->all());
        $this->assertSame($wedding, $tasks->firstWhere('key', 'wedding_day')['due_date']);
        $this->postJson('/api/v1/ai/timeline', ['wedding_date' => '2000-01-01'])->assertUnprocessable();
    }

    public function test_vendor_gets_template_reply_only_for_own_inquiry(): void
    {
        $owner = User::where('email', 'photo@farahna.test')->firstOrFail();
        $other = User::where('email', 'venue@farahna.test')->firstOrFail();
        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        $vendor = Vendor::where('user_id', $owner->id)->firstOrFail();
        $inquiry = Inquiry::create([
            'reference' => 'INQ-AI-TEST', 'user_id' => $customer->id, 'vendor_id' => $vendor->id,
            'event_type' => 'wedding', 'event_date' => now()->addMonths(3)->toDateString(), 'time_slot' => 'evening',
            'guest_count' => 200, 'budget_max' => 30000, 'message' => 'متاح اليوم ده؟', 'status' => 'new',
        ]);

        $this->actingAs($owner)->postJson("/api/v1/vendor/ai/inquiries/{$inquiry->id}/reply", ['tone' => 'formal', 'language' => 'ar'])
            ->assertOk()->assertJsonPath('data.ai', false)
            ->assertJsonPath('data.draft', fn ($draft) => str_contains($draft, $vendor->business_name));
        $this->actingAs($owner)->postJson("/api/v1/vendor/ai/inquiries/{$inquiry->id}/reply", ['language' => 'en'])
            ->assertOk()->assertJsonPath('data.draft', fn ($draft) => str_starts_with($draft, 'Hello'));
        $this->actingAs($other)->postJson("/api/v1/vendor/ai/inquiries/{$inquiry->id}/reply")->assertNotFound();
        $this->actingAs($customer)->postJson("/api/v1/vendor/ai/inquiries/{$inquiry->id}/reply")->assertForbidden();
    }

    public function test_listing_writer_and_insights_fallbacks(): void
    {
        $owner = User::where('email', 'venue@farahna.test')->firstOrFail();

        $this->actingAs($owner)->postJson('/api/v1/vendor/ai/listing', ['highlights' => 'حديقة وقاعة مكيفة'])
            ->assertOk()->assertJsonPath('data.ai', false)
            ->assertJsonStructure(['data' => ['tagline_ar', 'tagline_en', 'description_ar', 'description_en']]);

        $insights = $this->actingAs($owner)->getJson('/api/v1/vendor/ai/insights')->assertOk()->json('data');
        $this->assertCount(13, $insights['views']);
        $this->assertNotEmpty($insights['tips']);
        $this->assertArrayHasKey('percentile', $insights['price_position']);
    }

    public function test_review_summary_is_empty_without_ai_and_admin_sees_risk(): void
    {
        $vendor = Vendor::where('slug', 'delta-lens-mansoura')->firstOrFail();
        $this->getJson("/api/v1/vendors/{$vendor->id}/reviews/summary")->assertOk()
            ->assertJsonPath('data.ai', false)->assertJsonPath('data.summary', null);

        $customer = User::where('email', 'couple@farahna.test')->firstOrFail();
        Review::create(['user_id' => $customer->id, 'vendor_id' => $vendor->id, 'rating' => 5, 'comment' => 'Great', 'is_published' => false]);

        $admin = User::where('role', 'admin')->firstOrFail();
        $rows = collect($this->actingAs($admin)->getJson('/api/v1/admin/reviews')->assertOk()->json('data'));
        $flagged = $rows->firstWhere('comment', 'Great');
        $this->assertGreaterThanOrEqual(45, $flagged['risk']['score']);
        $this->assertContains('No linked Farahna booking', $flagged['risk']['reasons']);

        $this->actingAs($admin)->postJson("/api/v1/admin/reviews/{$rows->first()['id']}/ai-check")
            ->assertOk()->assertJsonPath('data.ai', false);
    }
}
