<?php

namespace App\Console\Commands;

use App\Services\ThemeFicheMatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MatchThemeFiches extends Command
{
    protected $signature = 'themes:match-fiches
        {--limit=50 : Maximum number of published fiches to assess}
        {--dry-run : Only count pending fiches, without calling AI or writing changes}';

    protected $description = 'Koppel nieuwe en gewijzigde fiches automatisch aan kalenderthema’s; behoud bestaande koppelingen';

    public function handle(ThemeFicheMatcher $matcher): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($limit === false) {
            $this->error('--limit moet minstens 1 zijn.');

            return self::FAILURE;
        }

        $themes = $matcher->catalogue();

        if ($themes->isEmpty()) {
            $this->error('Geen kalenderthema’s gevonden. Draai eerst themes:import.');

            return self::FAILURE;
        }

        $hash = $matcher->catalogueHash($themes);
        $this->info('Nog te beoordelen: '.$matcher->pending($hash)->count().' fiche(s).');

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        if (empty(config('ai.providers.anthropic.key'))) {
            $this->error('Geen Anthropic-sleutel geconfigureerd.');

            return self::FAILURE;
        }

        $lock = Cache::lock('themes:match-fiches', 7200);

        if (! $lock->get()) {
            $this->warn('Er loopt al een koppelronde.');

            return self::FAILURE;
        }

        $failed = 0;

        try {
            foreach ($matcher->pending($hash)->orderByDesc('id')->limit($limit)->get() as $fiche) {
                try {
                    $added = $matcher->match($fiche, $themes, $hash);
                    $this->line("{$fiche->slug}: {$added} koppeling(en) toegevoegd.");
                } catch (\Throwable $e) {
                    $failed++;
                    $this->warn("{$fiche->slug}: beoordeling mislukt, blijft open voor een volgende ronde.");
                    Log::warning('Automatische themakoppeling mislukt', [
                        'fiche_id' => $fiche->id,
                        'exception' => $e::class,
                    ]);
                }
            }
        } finally {
            $lock->release();
        }

        $this->info('Nog te beoordelen: '.$matcher->pending()->count().' fiche(s).');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
