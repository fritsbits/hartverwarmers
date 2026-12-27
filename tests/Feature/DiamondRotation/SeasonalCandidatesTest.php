<?php

namespace Tests\Feature\DiamondRotation;

use App\Models\DiamondRotation;
use App\Models\Fiche;
use App\Models\Theme;
use App\Models\ThemeOccurrence;
use App\Services\DiamondRotation\CandidateFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SeasonalCandidatesTest extends TestCase
{
    use RefreshDatabase;

    private function theme(string $slug, string $start, ?string $end = null): Theme
    {
        $theme = Theme::query()->firstWhere('slug', $slug) ?? Theme::factory()->create(['slug' => $slug]);

        ThemeOccurrence::factory()->for($theme)->create([
            'year' => (int) substr($start, 0, 4),
            'start_date' => $start,
            'end_date' => $end,
        ]);

        return $theme;
    }

    private function fiche(string $title, int $quality, Theme ...$themes): Fiche
    {
        $fiche = Fiche::factory()->published()->withScores(quality: $quality)->create(['title' => $title]);
        $fiche->themes()->attach(collect($themes)->pluck('id'));

        return $fiche;
    }

    /**
     * @return list<string>
     */
    private function titlesFor(string $month): array
    {
        return app(CandidateFinder::class)->candidates(Carbon::parse($month), 10)->pluck('title')->all();
    }

    public function test_january_skips_past_occasions_and_puts_timeless_before_upcoming(): void
    {
        $christmas = $this->theme('eerste-kerstdag', '2026-12-25');
        $school = $this->theme('terug-naar-school', '2026-09-01');
        $yoga = $this->theme('wereldyogadag', '2026-06-21');
        $valentine = $this->theme('valentijn', '2027-02-14');

        $this->fiche('Yogales - thema kerst', 91, $christmas, $yoga);
        $this->fiche('Herinneringen aan de juf', 90, $school);
        $this->fiche('Individueel: Woon- en leefplan', 85);
        $this->fiche('Valentijnsquiz', 95, $valentine);

        $this->assertSame(['Individueel: Woon- en leefplan', 'Valentijnsquiz'], $this->titlesFor('2027-01-01'));
    }

    public function test_title_reveals_the_occasion_without_a_theme_link(): void
    {
        $this->theme('eerste-kerstdag', '2026-12-25');
        $this->fiche('Yogales - thema kerst', 91);
        $this->fiche('Ontdek elkaars talenten', 70);

        $this->assertSame(['Ontdek elkaars talenten'], $this->titlesFor('2027-01-01'));
        $this->assertContains('Yogales - thema kerst', $this->titlesFor('2026-12-01'));
    }

    public function test_christmas_fiche_does_not_ride_along_on_yoga_day_or_winter(): void
    {
        $yoga = $this->theme('wereldyogadag', '2027-06-21');
        $winter = $this->theme('winter', '2026-12-21');
        $christmas = $this->theme('eerste-kerstdag', '2026-12-25');

        $this->fiche('Yogales - thema kerst', 91, $yoga);
        $this->fiche('Liedjes bij de stal', 91, $winter, $christmas);

        $this->assertSame([], $this->titlesFor('2027-06-01'));
        $this->assertSame([], $this->titlesFor('2027-01-01'));
    }

    public function test_loose_link_does_not_bind_a_timeless_fiche(): void
    {
        $mothersDay = $this->theme('moederdag', '2027-05-09');
        $coffeeDay = $this->theme('dag-van-de-koffie', '2026-10-01');
        $this->fiche('Maak samen koffie op grootmoeders wijze', 82, $mothersDay, $coffeeDay);

        $this->assertSame(['Maak samen koffie op grootmoeders wijze'], $this->titlesFor('2027-01-01'));
    }

    #[DataProvider('schoolMonths')]
    public function test_back_to_school_is_only_suggested_ahead_of_september(string $month, bool $expected): void
    {
        $this->theme('terug-naar-school', '2026-09-01');
        $this->fiche('Herinneringen uit de schooltijd', 85);

        $this->assertSame($expected, $this->titlesFor($month) !== []);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function schoolMonths(): array
    {
        return [
            'juli' => ['2026-07-01', false],
            'augustus' => ['2026-08-01', true],
            'september, al voorbij' => ['2026-09-01', false],
            'januari' => ['2027-01-01', false],
        ];
    }

    public function test_season_fiches_only_fit_their_own_months(): void
    {
        $this->fiche('Winterwandeling', 80);
        $this->fiche('Zomerbingo', 80);
        $this->fiche('Hersengymnastiek oktober 2026', 80);

        $this->assertSame(['Winterwandeling'], $this->titlesFor('2027-01-01'));
        $this->assertSame(['Zomerbingo'], $this->titlesFor('2027-07-01'));
        $this->assertSame(['Hersengymnastiek oktober 2026'], $this->titlesFor('2026-10-01'));
        $this->assertSame([], $this->titlesFor('2027-03-01'));
    }

    public function test_unassessed_fiches_stay_last_even_with_an_upcoming_theme(): void
    {
        $valentine = $this->theme('valentijn', '2027-02-14');
        Fiche::factory()->published()->create(['title' => 'Onbeoordeeld'])->themes()->attach($valentine);
        $this->fiche('Beoordeeld', 5);

        $this->assertSame(['Beoordeeld', 'Onbeoordeeld'], $this->titlesFor('2027-01-01'));
    }

    public function test_rotation_skips_an_outdated_automatic_pick_but_honours_the_admin(): void
    {
        Carbon::setTestNow('2027-01-01 06:00:00');
        $this->theme('eerste-kerstdag', '2026-12-25');
        $christmas = $this->fiche('Yogales - thema kerst', 91);
        $timeless = $this->fiche('Woon- en leefplan', 85);

        $rotation = DiamondRotation::factory()->create([
            'month' => '2027-01-01',
            'fiche_id' => $christmas->id,
            'suggested_fiche_ids' => [$christmas->id, $timeless->id],
            'chosen_via' => 'auto',
        ]);

        $this->artisan('diamonds:rotate')->assertSuccessful();
        $this->assertSame($timeless->id, $rotation->fresh()->fiche_id);

        $rotation->refresh()->update(['fiche_id' => $christmas->id, 'chosen_via' => 'admin', 'awarded_at' => null]);

        $this->artisan('diamonds:rotate')->assertSuccessful();
        $this->assertSame($christmas->id, $rotation->fresh()->fiche_id);
    }

    public function test_configured_themes_exist_in_the_calendar(): void
    {
        $slugs = array_column(json_decode(file_get_contents(database_path('seeders/data/themes.json')), true)['themes'], 'slug');

        $this->assertSame([], array_values(array_diff(array_keys(config('diamond-rotation.season_bound_themes')), $slugs)));
        $this->assertSame([], array_diff(config('diamond-rotation.loosely_linked_themes'), array_keys(config('diamond-rotation.season_bound_themes'))));
    }
}
