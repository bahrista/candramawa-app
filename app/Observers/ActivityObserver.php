<?php

namespace App\Observers;

use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Support\ActivityLog;
use Illuminate\Database\Eloquent\Model;

/** Logs create / update / delete of brands and content plans. */
class ActivityObserver
{
    public function created(Model $model): void
    {
        [$key, $noun, $label] = $this->describe($model);
        ActivityLog::record("$key.created", "Created $noun “{$label}”", $model);
    }

    public function updated(Model $model): void
    {
        $changes = array_diff_key($model->getChanges(), ['updated_at' => true]);
        if ($changes === []) {
            return;
        }

        [$key, $noun, $label] = $this->describe($model);

        if ($model instanceof ContentPlan && array_key_exists('status', $changes)) {
            $status = $model->status instanceof ContentStatus ? $model->status->label() : (string) $model->status;
            ActivityLog::record('content_plan.status', "Moved plan “{$label}” to $status", $model);

            return;
        }

        ActivityLog::record("$key.updated", "Updated $noun “{$label}”", $model);
    }

    public function deleted(Model $model): void
    {
        [$key, $noun, $label] = $this->describe($model);
        ActivityLog::record("$key.deleted", "Deleted $noun “{$label}”", $model);
    }

    public function restored(Model $model): void
    {
        [$key, $noun, $label] = $this->describe($model);
        ActivityLog::record("$key.restored", "Restored $noun “{$label}”", $model);
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function describe(Model $model): array
    {
        return $model instanceof Brand
            ? ['brand', 'brand', (string) $model->name]
            : ['content_plan', 'content plan', (string) $model->title];
    }
}
