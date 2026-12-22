<?php

namespace App\Observers;

use App\Jobs\AssessFicheQuality;
use App\Jobs\AssignFicheIcon;
use App\Models\Fiche;
use App\Models\OnboardingEmailLog;
use App\Notifications\FicheDiamondAwardedNotification;
use App\Support\HomeCache;
use Illuminate\Database\UniqueConstraintViolationException;

class FicheObserver
{
    private const CONTENT_FIELDS = ['description', 'materials', 'practical_tips', 'target_audience', 'title'];

    public function saving(Fiche $fiche): void
    {
        if ($fiche->isDirty(['published', 'title', 'description', 'aanleiding', 'practical_tips', 'materials', 'target_audience'])) {
            $fiche->themes_matched_at = null;
            $fiche->theme_match_catalogue_hash = null;
        }

        $fiche->completeness_score = $fiche->calculateCompletenessScore();
    }

    public function created(Fiche $fiche): void
    {
        AssignFicheIcon::dispatch($fiche);

        if ($fiche->published) {
            $this->dispatchQualityAssessment($fiche);
        }
    }

    public function updated(Fiche $fiche): void
    {
        if ($fiche->wasChanged(['published', 'title', 'description', 'aanleiding', 'practical_tips', 'materials', 'target_audience'])) {
            // A stale model may have originally loaded null markers, so assigning
            // null in saving alone does not guarantee they appear in its UPDATE.
            Fiche::query()->whereKey($fiche->id)->update([
                'themes_matched_at' => null,
                'theme_match_catalogue_hash' => null,
            ]);
        }

        if ($fiche->isDirty('title')) {
            AssignFicheIcon::dispatch($fiche);
        }

        $becamePublished = $fiche->isDirty('published') && $fiche->published;
        $contentChanged = $fiche->published && $fiche->isDirty(self::CONTENT_FIELDS);

        if ($becamePublished || $contentChanged) {
            $this->dispatchQualityAssessment($fiche);
        }

        if ($fiche->wasChanged('has_diamond') && $fiche->has_diamond) {
            $this->notifyDiamondAwarded($fiche);
        }
    }

    public function saved(Fiche $fiche): void
    {
        HomeCache::flush();
    }

    public function deleted(Fiche $fiche): void
    {
        HomeCache::flush();
    }

    public function restored(Fiche $fiche): void
    {
        HomeCache::flush();
    }

    private function notifyDiamondAwarded(Fiche $fiche): void
    {
        $owner = $fiche->user;
        if (! $owner || ! $owner->notify_on_kudos_milestones) {
            return;
        }

        $mailKey = "diamantje-{$fiche->id}";

        if (OnboardingEmailLog::where('user_id', $owner->id)->where('mail_key', $mailKey)->exists()) {
            return;
        }

        try {
            OnboardingEmailLog::create([
                'user_id' => $owner->id,
                'mail_key' => $mailKey,
                'sent_at' => now(),
            ]);
            $owner->notify(new FicheDiamondAwardedNotification($fiche));
        } catch (UniqueConstraintViolationException) {
            // Concurrent: another request already logged this diamantje.
        }
    }

    private function dispatchQualityAssessment(Fiche $fiche): void
    {
        if (empty(config('ai.providers.anthropic.key'))) {
            return;
        }

        if ($fiche->quality_assessed_at && $fiche->quality_assessed_at->diffInMinutes(now()) < 10) {
            return;
        }

        AssessFicheQuality::dispatch($fiche);
    }
}
