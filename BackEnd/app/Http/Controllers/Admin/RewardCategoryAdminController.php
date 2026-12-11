<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{RewardCategory, RewardItem, User};
use App\Services\RewardCategories;
use App\Support\AdminAudit;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

class RewardCategoryAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'categories' => RewardCategory::withCount('items')->orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $fields = RewardCategories::input($request->all());
        return $this->write($request, function ($actor) use ($fields) {
            $existing = RewardCategory::where('slug', $fields['slug'])->lockForUpdate()->first();
            if ($existing) {
                abort_unless(RewardCategories::sameLabels($existing, $fields), 409, __('messages.reward_category_conflict'));
                return response()->json(['success' => true, 'category' => $existing, 'reused' => true]);
            }
            $category = RewardCategory::create($fields);
            $this->audit($actor, 'created', $category, null, $category->toArray());
            return response()->json(['success' => true, 'category' => $category, 'reused' => false], 201);
        });
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $fields = RewardCategories::input($request->all());
        return $this->write($request, function ($actor) use ($id, $fields) {
            // Ascending category locks, including a possible slug collision.
            $rows = RewardCategory::where('id', $id)->orWhere('slug', $fields['slug'])->orderBy('id')->lockForUpdate()->get();
            $category = $rows->firstWhere('id', $id);
            abort_unless($category, 404);
            abort_if($rows->contains(fn ($row) => $row->id !== $id && $row->slug === $fields['slug']), 409, __('messages.reward_category_conflict'));
            $before = $category->toArray();
            $category->fill($fields);
            if ($category->isDirty()) {
                $category->save();
                $this->audit($actor, 'updated', $category, $before, $category->toArray());
            }
            return response()->json(['success' => true, 'category' => $category]);
        });
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->write($request, function ($actor) use ($id) {
            $category = RewardCategory::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if($category->items()->orderBy('id')->lockForUpdate()->first(['id']) !== null, 409, __('messages.reward_category_referenced'));
            $before = $category->toArray();
            $category->delete();
            $this->audit($actor, 'deleted', $category, $before, null);
            return response()->json(['success' => true]);
        });
    }

    public function reassign(Request $request, int $id): JsonResponse
    {
        $input = $request->validate(['target_id' => 'required|integer|exists:reward_categories,id|not_in:'.$id]);
        return $this->write($request, function ($actor) use ($id, $input) {
            $rows = RewardCategory::whereIn('id', [$id, $input['target_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($rows->has($id), 404);
            abort_unless($rows->has($input['target_id']), 422);
            $items = RewardItem::where('reward_category_id', $id)->orderBy('id')->lockForUpdate()->get(['id']);
            $ids = $items->modelKeys();
            if ($ids) {
                RewardItem::whereIn('id', $ids)->update(['reward_category_id' => $input['target_id']]);
                $this->audit($actor, 'reassigned', $rows[$id], $rows[$id]->labels(), $rows[$input['target_id']]->labels(), ['item_ids' => $ids]);
            }
            return response()->json(['success' => true, 'reassigned' => count($ids)]);
        });
    }

    private function write(Request $request, callable $operation): JsonResponse
    {
        return DB::transaction(function () use ($request, $operation) {
            // The shared barrier serializes slug decisions across different admins/CLI.
            RewardCategories::lockWrites();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->isAdminRole() && $actor->account_status !== 'suspended', 403);
            return $operation($actor);
        }, 3);
    }

    private function audit(User $actor, string $verb, RewardCategory $category, ?array $before, ?array $after, array $extra = []): void
    {
        AdminAudit::record($actor, 'reward_category_'.$verb, 'reward_category', $category->id,
            'Reward category '.$verb, ['before' => $before, 'after' => $after] + $extra,
            ['rewardCategory'.ucfirst($verb), ['name' => $category->name]]);
    }
}
