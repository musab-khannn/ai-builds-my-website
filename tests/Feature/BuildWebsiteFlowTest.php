<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Fact;
use App\Models\Question;
use App\Services\Ai\AiClient;
use App\Services\Research\FactExtractor;
use App\Services\Site\FactGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BuildWebsiteFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_flow_from_inputs_to_public_url_with_a_conflict(): void
    {
        Storage::fake('local');
        Http::fake(['*' => Http::response('<html><title>Shop</title><body>'.str_repeat('Fresh sweets made daily. ', 20).'Call 98200 11111</body></html>')]);

        $priceList = UploadedFile::fake()->createWithContent('prices.txt', "Kaju Katli - Rs 900\nMotichoor Ladoo - Rs 450\nCall us: 98200 22222\nAddress: Shop 4, Station Road, Andheri West");

        $this->post(route('businesses.store'), [
            'name' => 'Sharma Sweets', 'city' => 'Mumbai',
            'other_links' => 'https://sharmasweets.example',
            'owner_notes' => 'Open daily 9 am to 10 pm',
            'files' => [$priceList],
        ])->assertRedirect();

        $b = Business::firstOrFail();
        $this->post(route('businesses.research', $b))->assertRedirect(route('review.show', $b));

        // Two different phone numbers (website vs price list) -> the owner must decide.
        $q = Question::where('kind', 'conflict')->where('fact_key', 'phone')->firstOrFail();
        $this->assertCount(2, $q->options['choices']);
        $this->assertTrue($q->options['multi']);

        // Generating is blocked until the conflict is answered.
        $this->post(route('editor.generate', $b))->assertSessionHas('error');

        // Owner says both numbers are right.
        $this->post(route('questions.answer', $q), ['choice' => array_column($q->options['choices'], 'value')])->assertRedirect();
        $this->assertSame(2, $b->facts()->where('key', 'phone')->where('status', 'confirmed')->count());
        $this->assertSame(0, $b->questions()->where('kind', 'conflict')->where('status', 'open')->count());

        $this->post(route('facts.confirmAll', $b));
        $this->post(route('editor.generate', $b))->assertRedirect(route('editor.show', $b));

        $contact = $b->sections()->where('type', 'contact')->firstOrFail();
        $this->assertCount(2, $contact->content['phones']);
        $this->assertNotNull($b->sections()->where('type', 'pricing')->first());

        // Edit a section, then publish; the public URL serves the snapshot.
        $hero = $b->sections()->where('type', 'hero')->firstOrFail();
        $this->post(route('sections.update', $hero), ['content' => ['headline' => 'Mithai made fresh every morning']]);
        $this->post(route('editor.publish', $b))->assertSessionHas('ok');

        $b->refresh();
        $this->get(route('site.show', $b->slug))->assertOk()->assertSee('Mithai made fresh every morning')->assertSee('98200 22222');

        // Later edits do not change the live site until published again.
        $this->post(route('sections.update', $hero), ['content' => ['headline' => 'Draft headline']]);
        $this->get(route('site.show', $b->slug))->assertDontSee('Draft headline');
    }

    public function test_facts_whose_quote_is_not_in_the_source_are_flagged_and_not_auto_confirmed(): void
    {
        $this->app->bind(AiClient::class, fn () => new class implements AiClient {
            public function name(): string { return 'stub'; }
            public function search(string $q): array { return ['text' => '', 'sources' => []]; }
            public function json(string $task, string $s, string $p, array $c = [], array $i = []): array
            {
                $id = array_key_first($c['sources'] ?? [0 => '']);

                return ['facts' => [
                    ['key' => 'phone', 'value' => '98200 33333', 'source_id' => $id, 'evidence' => 'Call 98200 33333'],
                    // Hallucination: not in the source text.
                    ['key' => 'highlight', 'value' => 'Award-winning since 1985', 'source_id' => $id, 'evidence' => 'Award winning since 1985'],
                ]];
            }
        });

        $b = Business::create(['name' => 'Test Cafe', 'owner_notes' => 'Call 98200 33333 for orders']);
        $this->post(route('businesses.research', $b));

        $this->assertSame('confirmed', $b->facts()->where('key', 'phone')->first()->status);
        $invented = $b->facts()->where('key', 'highlight')->first();
        $this->assertFalse($invented->verified_quote);
        $this->assertSame('pending', $invented->status);

        // "Confirm all" must not confirm an unverified fact.
        $this->post(route('facts.confirmAll', $b));
        $this->assertSame('pending', $invented->fresh()->status);
    }

    public function test_same_name_businesses_make_the_owner_choose(): void
    {
        config(['services.ai.web_search' => true]);
        $this->app->bind(AiClient::class, fn () => new class implements AiClient {
            public function name(): string { return 'stub'; }
            public function search(string $q): array { return ['text' => 'Two shops called Royal Bakery: one in Bandra, one in Thane.', 'sources' => []]; }
            public function json(string $task, string $s, string $p, array $c = [], array $i = []): array
            {
                return match ($task) {
                    'identify_candidates' => ['candidates' => [
                        ['label' => 'Royal Bakery - Bandra', 'details' => 'Hill Road, Bandra. Phone 98200 44444', 'matches_owner_hints' => false],
                        ['label' => 'Royal Bakery - Thane', 'details' => 'Gokhale Road, Thane. Phone 98200 55555', 'matches_owner_hints' => false],
                    ]],
                    'extract_facts' => ['facts' => collect($c['sources'])->map(function ($text, $id) {
                        preg_match('/Phone (\d+ \d+)/', $text, $m);

                        return $m ? ['key' => 'phone', 'value' => $m[1], 'source_id' => $id, 'evidence' => 'Phone '.$m[1]] : null;
                    })->filter()->values()->all()],
                    default => [],
                };
            }
        });

        $b = Business::create(['name' => 'Royal Bakery', 'city' => 'Mumbai']);
        $this->post(route('businesses.research', $b));

        $q = $b->questions()->where('kind', 'identity')->firstOrFail();
        $this->assertSame(0, $b->facts()->where('key', 'phone')->count(), 'nothing from either candidate is used before the owner picks');

        $thane = collect($q->options)->firstWhere('label', 'Royal Bakery - Thane');
        $this->post(route('questions.answer', $q), ['choice' => $thane['value']]);

        $this->assertSame(['98200 55555'], $b->facts()->where('key', 'phone')->pluck('value')->all());
        $this->assertSame('ignored', $b->sources()->where('label', 'like', '%Bandra%')->first()->status);
    }

    public function test_blocked_social_page_asks_the_owner_to_paste_details(): void
    {
        Http::fake(['instagram.com/*' => Http::response('<html><body>Log in to Instagram to see photos</body></html>')]);

        $b = Business::create(['name' => 'Glow Salon', 'social_links' => ['https://instagram.com/glowsalon']]);
        $this->post(route('businesses.research', $b));

        $this->assertSame('blocked', $b->sources()->where('type', 'social')->first()->status);
        $q = $b->questions()->where('kind', 'blocked_source')->firstOrFail();

        $this->post(route('questions.answer', $q), ['text' => "Glow Salon\nBridal makeup - Rs 15000\nCall 98200 66666"]);
        $this->assertTrue($b->facts()->where('key', 'phone')->where('value', 'like', '%98200 66666%')->exists());
    }

    public function test_fact_guard_flags_invented_numbers_and_puffery(): void
    {
        $facts = collect([new Fact(['key' => 'price', 'value' => 'Haircut: ₹300'])]);
        $warnings = (new FactGuard)->check(['body' => 'The best salon in town, serving 500+ customers. Haircut ₹300.'], $facts);

        $this->assertTrue(collect($warnings)->contains(fn ($w) => str_contains($w, '500')));
        $this->assertTrue(collect($warnings)->contains(fn ($w) => str_contains($w, 'best')));
        $this->assertFalse(collect($warnings)->contains(fn ($w) => str_contains($w, '300')));
    }

    public function test_phone_numbers_in_different_formats_are_the_same_value(): void
    {
        $this->assertSame(
            FactExtractor::normalizeValue('phone', '+91 98200 12345'),
            FactExtractor::normalizeValue('phone', '098200-12345')
        );
        $this->assertTrue(FactExtractor::quoteIsIn('Kaju Katli – Rs. 900', "Menu\nKAJU KATLI - Rs 900 per kg"));
    }
}
