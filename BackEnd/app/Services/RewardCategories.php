<?php

namespace App\Services;

use App\Models\{RewardCategory, RewardItem};
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class RewardCategories
{
    public static function lockWrites(): void
    {
        // Join the global lock order without blocking taxonomy maintenance during
        // an operations pause: these edits do not admit motion or spend points.
        app(SettingsStore::class)->initialize('ops', ['paused' => false]);
    }

    public static function clean(?string $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value ?? ''));
        return $value === '' ? null : $value;
    }

    public static function input(array $input): array
    {
        $fields = [];
        foreach (['name', 'name_en', 'name_id'] as $key) {
            $value = $input[$key] ?? null;
            $fields[$key] = is_string($value) || $value === null ? self::clean($value) : $value;
        }
        $fields = Validator::make($fields, ['name' => 'required|string|max:50',
            'name_en' => 'nullable|string|max:50', 'name_id' => 'nullable|string|max:50'])->validate();
        $fields['slug'] = Str::slug($fields['name']);
        Validator::make($fields, ['slug' => 'required|string|max:150'])->validate();
        return $fields;
    }

    public static function sameLabels(RewardCategory $category, array $fields): bool
    {
        // Case-insensitive base names share a slug; translations must agree exactly.
        return mb_strtolower($category->name) === mb_strtolower($fields['name'])
            && $category->name_en === $fields['name_en'] && $category->name_id === $fields['name_id'];
    }

    /** A deterministic, read-only review: never fuzzy-link or guess translations. */
    public function backfillReport(bool $lock = false): array
    {
        $query = RewardItem::orderBy('id');
        $categories = RewardCategory::orderBy('id');
        if ($lock) {
            $categories->lockForUpdate();
            $query->lockForUpdate();
        }
        $existing = $categories->get()->keyBy('slug');
        $rows = $query->get();
        $groups = [];
        $review = [];
        foreach ($rows as $row) {
            if ($row->reward_category_id !== null) continue;
            $raw = array_map(fn ($key) => $row->getRawOriginal($key), ['category', 'category_en', 'category_id']);
            if (self::clean($raw[0]) === null) continue;
            try {
                $fields = self::input(array_combine(['name', 'name_en', 'name_id'], $raw));
                $groups[$fields['slug']][] = ['item_id' => $row->id, 'labels' => $fields, 'legacy' => $raw];
            } catch (\Illuminate\Validation\ValidationException $e) {
                $review[] = ['item_id' => $row->id, 'legacy' => $raw, 'reason' => 'invalid_labels'];
            }
        }
        $mapping = [];
        foreach ($groups as $slug => $group) {
            $first = $group[0]['labels'];
            $consistent = collect($group)->every(fn ($row) => $row['labels'] === $first);
            $category = $existing->get($slug);
            if (!$consistent || ($category && !self::sameLabels($category, $first))) {
                foreach ($group as $row) $review[] = $row + ['reason' => 'conflicting_or_near_duplicate_labels'];
                continue;
            }
            foreach ($group as $row) $mapping[] = $row + ['target_id' => $category?->id];
        }
        usort($mapping, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);
        usort($review, fn ($a, $b) => $a['item_id'] <=> $b['item_id']);
        $report = ['mapping' => $mapping, 'review' => $review];
        return $report + ['confirmation' => hash('sha256', json_encode($report, JSON_THROW_ON_ERROR))];
    }
}
