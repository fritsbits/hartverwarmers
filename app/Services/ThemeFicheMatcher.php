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
        $prompt = "Activiteitenfiche:\n".json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            ."\n\nKalenderthema's:\n".$themes->toJson(JSON_UNESCAPED_UNICODE);
        $themeIds = [];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $response = (new FicheThemeMatchAgent($themes->pluck('slug')->all()))->prompt($prompt);
            $matches = $response['matches'] ?? null;

            if (! is_array($matches)) {
                throw new \RuntimeException('Geen geldige lijst met themavoorstellen ontvangen.');
            }

            $themeIds = [];
            $unknownSlugs = [];

            foreach ($matches as $match) {
                $slug = is_array($match) ? ($match['slug'] ?? null) : null;
                $theme = is_string($slug) ? $themes->firstWhere('slug', $slug) : null;

                if ($theme === null) {
                    $unknownSlugs[] = $slug;
                } else {
                    $themeIds[] = $theme->id;
                }
            }

            if ($unknownSlugs === []) {
                break;
            }

            if ($attempt === 1) {
                throw new \RuntimeException('Onbekend kalenderthema ontvangen.');
            }

            $prompt .= "\n\nOngeldige slugs uit het vorige antwoord: "
                .json_encode($unknownSlugs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                ."\nGeef de volledige beoordeling opnieuw. Kopieer slugs letter voor letter uit de catalogus hierboven. "
                .'Laat een voorgesteld thema weg als het niet in die catalogus staat. Een lege lijst is geldig.';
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
