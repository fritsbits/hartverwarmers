<?php

namespace Tests\Feature\Commands;

use App\Ai\Agents\FicheThemeMatchAgent;
use App\Models\Fiche;
use App\Models\Theme;
use App\Services\ThemeFicheMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\ObjectSchema;
use Tests\TestCase;

class MatchThemeFichesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.providers.anthropic.key' => 'test-key']);
    }

    public function test_theme_slugs_are_constrained_to_the_catalogue(): void
    {
        $slugs = ['nieuwjaar', 'kerstmis'];
        $agent = new FicheThemeMatchAgent($slugs);
        $schema = (new ObjectSchema($agent->schema(new JsonSchemaTypeFactory)))->toArray();

        $this->assertSame($slugs, $schema['properties']['matches']['items']['properties']['slug']['enum'] ?? null);
    }

    public function test_it_adds_matches_preserves_curated_links_and_processes_each_fiche_once(): void
    {
        $curated = Theme::factory()->create();
        $automatic = Theme::factory()->create();
        $fiche = Fiche::factory()->published()->create();
        $fiche->themes()->attach($curated);
        $calls = 0;
        FicheThemeMatchAgent::fake(function () use ($automatic, &$calls) {
            $calls++;

            return ['matches' => [['slug' => $automatic->slug]]];
        });

        $this->artisan('themes:match-fiches')->assertSuccessful();
        FicheThemeMatchAgent::assertPrompted(function ($prompt) use ($curated, $automatic): bool {
            $schema = (new ObjectSchema($prompt->agent->schema(new JsonSchemaTypeFactory)))->toArray();

            return $schema['properties']['matches']['items']['properties']['slug']['enum'] === [$curated->slug, $automatic->slug];
        });
        $this->assertNotNull($fiche->fresh()->themes_matched_at);
        $this->assertDatabaseHas('fiche_theme', ['fiche_id' => $fiche->id, 'theme_id' => $curated->id, 'is_automatic' => false]);
        $this->assertDatabaseHas('fiche_theme', ['fiche_id' => $fiche->id, 'theme_id' => $automatic->id, 'is_automatic' => true]);

        $this->artisan('themes:match-fiches')->assertSuccessful();
        $this->assertSame(1, $calls);
    }

    public function test_a_valid_empty_answer_is_processed_and_drafts_are_ignored(): void
    {
        Theme::factory()->create();
        $fiche = Fiche::factory()->published()->create();
        $draft = Fiche::factory()->create(['published' => false]);
        FicheThemeMatchAgent::fake(fn () => ['matches' => []]);

        $this->artisan('themes:match-fiches')->assertSuccessful();

        $this->assertNotNull($fiche->fresh()->themes_matched_at);
        $this->assertNull($draft->fresh()->themes_matched_at);
        $this->assertDatabaseCount('fiche_theme', 0);
        $this->assertSame(0, app(ThemeFicheMatcher::class)->pending()->count());
    }

    public function test_failed_calls_remain_pending_and_can_be_retried(): void
    {
        Theme::factory()->create();
        $fiche = Fiche::factory()->published()->create();
        FicheThemeMatchAgent::fake(fn () => throw new \RuntimeException('API unavailable'));

        $this->artisan('themes:match-fiches')->assertFailed();
        $this->assertNull($fiche->fresh()->themes_matched_at);

        FicheThemeMatchAgent::fake(fn () => ['matches' => []]);
        $this->artisan('themes:match-fiches')->assertSuccessful();
        $this->assertNotNull($fiche->fresh()->themes_matched_at);
    }

    public function test_unknown_slugs_do_not_mark_a_fiche_as_processed(): void
    {
        Theme::factory()->create();
        $fiche = Fiche::factory()->published()->create();
        $calls = 0;
        FicheThemeMatchAgent::fake(function () use (&$calls) {
            $calls++;

            return ['matches' => [['slug' => 'verzonnen']]];
        });

        $this->artisan('themes:match-fiches')->assertFailed();

        $this->assertNull($fiche->fresh()->themes_matched_at);
        $this->assertDatabaseCount('fiche_theme', 0);
        $this->assertSame(2, $calls);
    }

    public function test_it_requests_a_corrected_assessment_before_saving_unknown_slugs(): void
    {
        $theme = Theme::factory()->create(['slug' => 'poezieweek']);
        Theme::factory()->create(['slug' => 'nieuwjaar']);
        $fiche = Fiche::factory()->published()->create();
        FicheThemeMatchAgent::fake([
            ['matches' => [['slug' => 'nieuwjaar'], ['slug' => 'poëzieweek']]],
            ['matches' => [['slug' => 'poezieweek']]],
        ]);

        $this->artisan('themes:match-fiches')->assertSuccessful();

        FicheThemeMatchAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'Ongeldige slugs uit het vorige antwoord:')
            && str_contains($prompt->prompt, 'poëzieweek'));
        $this->assertNotNull($fiche->fresh()->themes_matched_at);
        $this->assertDatabaseHas('fiche_theme', ['fiche_id' => $fiche->id, 'theme_id' => $theme->id, 'is_automatic' => true]);
        $this->assertDatabaseCount('fiche_theme', 1);
    }

    public function test_limit_and_dry_run_do_not_lose_unprocessed_fiches(): void
    {
        Theme::factory()->create();
        Fiche::factory()->published()->count(3)->create();
        FicheThemeMatchAgent::fake(fn () => ['matches' => []]);

        $this->artisan('themes:match-fiches', ['--dry-run' => true])->assertSuccessful();
        FicheThemeMatchAgent::assertNeverPrompted();
        $this->assertSame(3, app(ThemeFicheMatcher::class)->pending()->count());

        $this->artisan('themes:match-fiches', ['--limit' => 2])->assertSuccessful();
        $this->assertSame(1, app(ThemeFicheMatcher::class)->pending()->count());
    }

    public function test_new_themes_and_republication_trigger_a_new_assessment(): void
    {
        Theme::factory()->create();
        $fiche = Fiche::factory()->published()->create();
        FicheThemeMatchAgent::fake(fn () => ['matches' => []]);
        $this->artisan('themes:match-fiches')->assertSuccessful();

        Theme::factory()->create();
        $this->assertSame(1, app(ThemeFicheMatcher::class)->pending()->count());
        $this->artisan('themes:match-fiches')->assertSuccessful();

        $fiche->refresh()->update(['published' => false]);
        $fiche->update(['published' => true]);
        $this->assertSame(1, app(ThemeFicheMatcher::class)->pending()->count());
    }

    public function test_edits_during_an_ai_call_remain_pending(): void
    {
        Theme::factory()->create();
        $fiche = Fiche::factory()->published()->create();
        FicheThemeMatchAgent::fake(function () use ($fiche) {
            $fiche->update(['title' => 'Gewijzigd tijdens de beoordeling']);

            return ['matches' => []];
        });

        $this->artisan('themes:match-fiches')->assertFailed();
        $this->assertSame(1, app(ThemeFicheMatcher::class)->pending()->count());
    }

    public function test_a_stale_model_edit_invalidates_a_completed_assessment(): void
    {
        Theme::factory()->create();
        $fiche = Fiche::factory()->published()->create();
        FicheThemeMatchAgent::fake(fn () => ['matches' => []]);
        $this->artisan('themes:match-fiches')->assertSuccessful();

        $fiche->update(['title' => 'Een nieuwe inhoudelijke richting']);

        $this->assertSame(1, app(ThemeFicheMatcher::class)->pending()->count());
    }

    public function test_import_preserves_automatic_links_and_they_do_not_count_as_drift(): void
    {
        $fiche = Fiche::factory()->published()->create();
        $path = tempnam(sys_get_temp_dir(), 'theme-match-import-');
        file_put_contents($path, json_encode(['themes' => [[
            'slug' => 'nieuwjaar', 'title' => 'Nieuwjaar', 'recurrence_rule' => 'fixed', 'fiche_slugs' => [],
        ]]]));
        config(['themes.file' => $path]);

        try {
            $this->artisan('themes:import', ['--file' => $path])->assertSuccessful();
            FicheThemeMatchAgent::fake([['matches' => [['slug' => 'nieuwjaar']]]]);
            $this->artisan('themes:match-fiches')->assertSuccessful();
            $this->artisan('themes:import', ['--file' => $path])->assertSuccessful();

            $this->assertDatabaseCount('fiche_theme', 1);
            $this->assertNotNull($fiche->fresh()->themes_matched_at);
            $this->artisan('themes:health-check')->assertSuccessful();
            $snapshot = cache()->get('themes:health-check:snapshot');
            $this->assertSame(0, $snapshot['drift']['count']);
            $this->assertSame(0, $snapshot['fiches_after_watermark']);
        } finally {
            unlink($path);
        }
    }

    public function test_import_preserves_automatic_links_of_a_soft_deleted_fiche(): void
    {
        $theme = Theme::factory()->create(['slug' => 'nieuwjaar']);
        $fiche = Fiche::factory()->published()->create();
        $fiche->themes()->attach($theme->id, ['is_automatic' => true]);
        $fiche->delete();
        $path = tempnam(sys_get_temp_dir(), 'themes-restore-');
        file_put_contents($path, json_encode(['themes' => [[
            'slug' => 'nieuwjaar', 'title' => 'Nieuwjaar', 'recurrence_rule' => 'fixed', 'fiche_slugs' => [],
        ]]]));

        try {
            $this->artisan('themes:import', ['--file' => $path])->assertSuccessful();
            $fiche->restore();
            $this->assertSame([$theme->id], $fiche->themes()->pluck('themes.id')->all());
        } finally {
            unlink($path);
        }
    }
}
