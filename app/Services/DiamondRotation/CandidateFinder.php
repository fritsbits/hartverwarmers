<?php

namespace App\Services\DiamondRotation;

use App\Models\Fiche;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class CandidateFinder
{
    /**
     * Published fiches without a diamond that still make sense in the given
     * month, best first. Unassessed fiches sort last. Timeless fiches come
     * before fiches about an upcoming occasion, which only fill the list when
     * timeless ones run out. Within each group quality score decides and
     * community engagement breaks ties.
     *
     * @return Collection<int, Fiche>
     */
    public function candidates(CarbonInterface $month, int $limit = 4): Collection
    {
        $fit = SeasonalFit::forMonth($month);

        return Fiche::query()
            ->published()
            ->where('has_diamond', false)
            ->with(['user', 'initiative', 'themes'])
            ->withCount(['likes', 'comments'])
            ->get()
            ->filter(fn (Fiche $fiche) => $fit->isTimely($fiche))
            ->sortByDesc(fn (Fiche $fiche) => [
                $fiche->quality_score !== null,
                $fit->isTimeless($fiche),
                $fiche->quality_score,
                $fiche->likes_count,
                $fiche->created_at?->getTimestamp(),
            ])
            ->take($limit)
            ->values();
    }
}
