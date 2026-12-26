<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\LeadDisqualificationReason;
use App\Models\LeadInterest;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Services\AuditLogger;
use App\Services\Leads\LeadAccess;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LeadConfigurationController extends Controller
{
    public function __construct(private readonly LeadAccess $access, private readonly AuditLogger $audit) {}

    public function sources(Request $request): JsonResponse { return $this->list($request, 'sources'); }
    public function statuses(Request $request): JsonResponse { return $this->list($request, 'statuses'); }
    public function interests(Request $request): JsonResponse { return $this->list($request, 'interests'); }
    public function reasons(Request $request): JsonResponse { return $this->list($request, 'reasons'); }

    public function store(Request $request, string $type): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('leads.configuration'), 403);
        $model = $this->model($type);
        $org = $this->access->organizationId($actor);
        $data = $request->validate($this->rules($type, true));
        $this->uniqueName($model, $org, $data['name']);
        $slug = $base = Str::slug($data['name']) ?: 'item';
        for ($i = 2; $model::query()->where('organization_id', $org)->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }
        $item = $model::query()->create([...$this->defaults($data), 'organization_id' => $org, 'slug' => $slug, 'is_active' => true]);
        $this->audit->log($this->action($type), $actor, $item, newValues: ['created' => true, 'name' => $item->name], organizationId: $org, request: $request);

        return ApiResponse::created($item->fresh(), 'Lead configuration created.');
    }

    public function update(Request $request, string $type, int $id): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('leads.configuration'), 403);
        $model = $this->model($type);
        $org = $this->access->organizationId($actor);
        $data = $this->defaults($request->validate($this->rules($type, false)));

        $item = DB::transaction(function () use ($model, $org, $id, $data, $type, $actor, $request) {
            $item = $model::query()->where('organization_id', $org)->lockForUpdate()->findOrFail($id);
            if (isset($data['name'])) {
                $this->uniqueName($model, $org, $data['name'], $id);
            }
            if ($type === 'statuses') {
                $this->guardStatus($item, $data);
            }
            $old = $item->only(array_keys($data));
            if (! empty($data['is_default'])) {
                LeadStatus::query()->where('organization_id', $org)->whereKeyNot($id)->where('is_default', true)->update(['is_default' => false]);
            }
            // The slug is a permanent identifier: renaming an entry must not break anything that refers to it.
            $item->update($data);
            $this->audit->log($this->action($type), $actor, $item, oldValues: $old, newValues: $data, organizationId: $org, request: $request);

            return $item;
        });

        return ApiResponse::success($item->fresh(), 'Lead configuration updated.');
    }

    /** @param array<string, mixed> $data */
    private function guardStatus(LeadStatus $status, array $data): void
    {
        $deactivating = array_key_exists('is_active', $data) && ! $data['is_active'];
        abort_if($deactivating && $status->is_default, 409, 'Choose another default status before deactivating this one.');
        abort_if($deactivating && $status->is_system, 409, 'System lead statuses cannot be deactivated.');
        abort_if($status->is_system && isset($data['lifecycle_category']) && $data['lifecycle_category'] !== $status->lifecycle_category, 409, 'The stage of a system status cannot be changed.');
        $category = $data['lifecycle_category'] ?? $status->lifecycle_category;
        abort_if(($status->is_default || ! empty($data['is_default'])) && $category === 'disqualified', 409, 'A disqualified status cannot be the default.');
        abort_if(! empty($data['is_default']) && ! ($data['is_active'] ?? $status->is_active), 409, 'Activate the status before making it the default.');
    }

    private function list(Request $request, string $type): JsonResponse
    {
        abort_unless($request->user()->can('leads.view'), 403);
        $items = $this->model($type)::query()->where('organization_id', $this->access->organizationId($request->user()))
            ->withCount('leads')->orderBy('sort_order')->orderBy('name')->get();

        return ApiResponse::success($items, 'Lead configuration retrieved.');
    }

    /** @return array<string, string> */
    private function rules(string $type, bool $creating): array
    {
        $rules = ['name' => ($creating ? '' : 'sometimes|').'required|string|max:120', 'description' => 'nullable|string|max:1000',
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'sort_order' => 'nullable|integer|min:0|max:100000'];
        if (! $creating) {
            $rules['is_active'] = 'sometimes|required|boolean';
        }
        if ($type === 'statuses') {
            $rules['lifecycle_category'] = 'nullable|in:new,open,qualified,on_hold,disqualified';
            if (! $creating) {
                $rules['is_default'] = 'sometimes|accepted';
            }
        }

        return $rules;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function defaults(array $data): array
    {
        foreach (['sort_order' => 0, 'lifecycle_category' => 'open'] as $key => $value) {
            if (array_key_exists($key, $data)) {
                $data[$key] ??= $value;
            }
        }

        return $data;
    }

    private function uniqueName(string $model, int $org, string $name, ?int $exceptId = null): void
    {
        if ($model::query()->where('organization_id', $org)->where('name', $name)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists()) {
            throw ValidationException::withMessages(['name' => 'This name is already used.']);
        }
    }

    /** @return class-string<LeadSource|LeadStatus|LeadInterest|LeadDisqualificationReason> */
    private function model(string $type): string
    {
        return match ($type) {
            'sources' => LeadSource::class, 'statuses' => LeadStatus::class, 'interests' => LeadInterest::class, 'reasons' => LeadDisqualificationReason::class,
            default => abort(404),
        };
    }

    private function action(string $type): AuditAction
    {
        return match ($type) {
            'sources' => AuditAction::LeadSourceUpdated, 'statuses' => AuditAction::LeadStatusConfigUpdated, default => AuditAction::LeadInterestUpdated,
        };
    }
}
