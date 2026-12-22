<?php

namespace App\Services;

use App\Ai\Agents\FicheThemeMatchAgent;
use App\Models\Fiche;
use App\Models\Theme;
use App\Support\ThemeCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ThemeFicheMatcher
{
    public function catalogue(): Collection
    {
        return Theme::query()->orderBy('id')->get(['id', 'slug', 'title', 'description']);
    }

    public function catalogueHash(?Collection $themes = null): string
    {
        return hash('sha256', ($themes ?? $this->catalogue())->toJson());
    }

    public function pending(?string $catalogueHash = null): Builder
    {
        $catalogueHash ??= $this->catalogueHash();

        return Fiche::query()->published()->where(function (Builder $query) use ($catalogueHash) {
            $query->whereNull('themes_matched_at')
                ->orWhereNull('theme_match_catalogue_hash')
                ->orWhere('theme_match_catalogue_hash', '!=', $catalogueHash);
        });
    }

    public function match(Fiche $fiche, Collection $themes, string $catalogueHash): int
    {
        $content = $this->content($fiche);
        $response = (new FicheThemeMatchAgent($themes->pluck('slug')->all()))->prompt(
            "Activiteitenfiche:\n".json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            ."\n\nKalenderthema's:\n".$themes->toJson(JSON_UNESCAPED_UNICODE),
        );
        $matches = $response['matches'] ?? null;

        if (! is_array($matches)) {
            throw new \RuntimeException('Geen geldige lijst met themavoorstellen ontvangen.');
        }

        $themeIds = [];

        foreach ($matches as $match) {
            $slug = is_array($match) ? ($match['slug'] ?? null) : null;
            $theme = is_string($slug) ? $themes->firstWhere('slug', $slug) : null;

            if ($theme === null) {
                throw new \RuntimeException('Onbekend kalenderthema ontvangen.');
            }

            $themeIds[] = $theme->id;
        }

        $added = DB::transaction(function () use ($fiche, $content, $themeIds, $catalogueHash): int {
            $current = Fiche::query()->lockForUpdate()->find($fiche->id);

            if ($current === null || ! $current->published || $this->content($current) !== $content) {
                throw new \RuntimeException('De fiche is gewijzigd tijdens de beoordeling; wordt opnieuw geprobeerd.');
            }

            $existing = $current->themes()->pluck('themes.id')->all();
            $newIds = array_values(array_unique(array_diff($themeIds, $existing)));
            $current->themes()->syncWithoutDetaching(array_fill_keys($newIds, ['is_automatic' => true]));
            $current->forceFill([
                'themes_matched_at' => now(),
                'theme_match_catalogue_hash' => $catalogueHash,
            ])->saveQuietly();

            return count($newIds);
        });

        if ($added > 0) {
            ThemeCache::flush();
        }

        return $added;
    }

    private function content(Fiche $fiche): array
    {
        return $fiche->only(['title', 'description', 'aanleiding', 'practical_tips', 'materials', 'target_audience']);
    }
}
