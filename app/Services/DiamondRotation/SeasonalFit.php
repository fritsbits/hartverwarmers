<?php

namespace App\Services\DiamondRotation;

use App\Models\Fiche;
use App\Models\ThemeOccurrence;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Judges whether a fiche is still useful as the diamond of a given month:
 * about something that is yet to come, or not tied to the calendar at all.
 */
class SeasonalFit
{
    /**
     * @param  Collection<int, string>  $upcomingThemeSlugs
     */
    private function __construct(private int $month, private Collection $upcomingThemeSlugs) {}

    public static function forMonth(CarbonInterface $month): self
    {
        $first = $month->copy()->startOfMonth();
        $last = $first->copy()->endOfMonth()->toDateString();
        $from = $first->copy()->addDays(config('diamond-rotation.lead_days'))->toDateString();
        $until = $first->copy()->endOfMonth()->addDays(config('diamond-rotation.lookahead_days'))->toDateString();

        $upcoming = ThemeOccurrence::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $starting) => $starting
                    ->whereDate('start_date', '>=', $from)
                    ->whereDate('start_date', '<=', $until))
                ->orWhere(fn (Builder $ongoing) => $ongoing
                    ->whereDate('start_date', '<', $from)
                    ->whereDate('end_date', '>=', $last)))
            ->with('theme:id,slug')
            ->get()
            ->pluck('theme.slug')
            ->unique()
            ->values();

        return new self($first->month, $upcoming);
    }

    public function isTimeless(Fiche $fiche): bool
    {
        [$days, $seasons] = $this->occasions($fiche);

        return $days->isEmpty() && $seasons->isEmpty();
    }

    /**
     * A specific day outranks a season, so a Christmas fiche that is also
     * linked to winter does not stay eligible until March.
     */
    public function isTimely(Fiche $fiche): bool
    {
        [$days, $seasons] = $this->occasions($fiche);

        if ($days->isNotEmpty()) {
            return $days->intersect($this->upcomingThemeSlugs)->isNotEmpty();
        }

        return $seasons->isEmpty() || $seasons->contains(
            fn (string $season) => in_array($this->month, config("diamond-rotation.seasons.{$season}"), true)
        );
    }

    /**
     * The title is the strongest signal; theme links only decide when it names
     * no occasion.
     *
     * @return array{0: Collection<int, string>, 1: Collection<int, string>}
     */
    private function occasions(Fiche $fiche): array
    {
        [$days, $seasons] = $this->occasionsInTitle($fiche);

        return $days->isEmpty() && $seasons->isEmpty()
            ? $this->linkedOccasions($fiche)
            : [$days, $seasons];
    }

    /**
     * @return array{0: Collection<int, string>, 1: Collection<int, string>}
     */
    private function occasionsInTitle(Fiche $fiche): array
    {
        return [
            collect(config('diamond-rotation.season_bound_themes'))
                ->filter(fn (array $keywords) => $this->titleMentions($fiche, $keywords))
                ->keys(),
            collect(config('diamond-rotation.seasons'))
                ->keys()
                ->filter(fn (string $season) => $this->titleMentions($fiche, [$season]))
                ->values(),
        ];
    }

    /**
     * @return array{0: Collection<int, string>, 1: Collection<int, string>}
     */
    private function linkedOccasions(Fiche $fiche): array
    {
        $slugs = $fiche->themes->pluck('slug');

        return [
            $slugs->intersect(array_keys(config('diamond-rotation.season_bound_themes')))
                ->diff(config('diamond-rotation.loosely_linked_themes'))
                ->values(),
            $slugs->intersect(array_keys(config('diamond-rotation.seasons')))->values(),
        ];
    }

    /**
     * Matches at the start of a word, so "kerstbingo" counts for Christmas but
     * "talenten" does not count for "lente".
     *
     * @param  list<string>  $keywords
     */
    private function titleMentions(Fiche $fiche, array $keywords): bool
    {
        $pattern = implode('|', array_map(fn (string $keyword) => preg_quote($keyword, '/'), $keywords));

        return preg_match("/\b(?:{$pattern})/iu", $fiche->title) === 1;
    }
}
