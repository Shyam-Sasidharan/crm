<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Common\UploadImageRequest;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileUploadService;
use App\Services\OrganizationContext;
use App\Services\SettingsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(
        private readonly OrganizationContext $orgContext,
        private readonly SettingsService $settingsService,
        private readonly FileUploadService $uploads,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('settings.view'), 403, 'You do not have permission to view settings.');

        $organization = $this->resolveOrganization($user);

        return ApiResponse::success(
            $this->settingsService->getForOrganization($organization),
            'Organization settings retrieved successfully.',
        );
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organization = $this->resolveOrganization($user);

        $diff = $this->settingsService->update($organization, $request->validated());

        $this->auditLogger->log(
            action: AuditAction::SettingsUpdated,
            actor: $user,
            subject: $organization,
            oldValues: $diff['old'],
            newValues: $diff['new'],
            organizationId: $organization->id,
            request: $request,
        );

        return ApiResponse::success(
            $diff['new'],
            'Organization settings saved successfully.',
        );
    }

    public function uploadLogo(UploadImageRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('settings.update'), 403, 'You do not have permission to update the organization logo.');

        $organization = $this->resolveOrganization($user);
        $path = $this->uploads->replaceImage($request->file('image'), 'logos', $organization->logo_path);
        $organization->forceFill(['logo_path' => $path])->save();

        $this->auditLogger->log(
            action: AuditAction::SettingsLogoUpdated,
            actor: $user,
            subject: $organization,
            organizationId: $organization->id,
            request: $request,
        );

        return ApiResponse::success(
            $this->settingsService->getForOrganization($organization->fresh()),
            'Organization logo updated successfully.',
        );
    }

    public function deleteLogo(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('settings.update'), 403, 'You do not have permission to remove the organization logo.');

        $organization = $this->resolveOrganization($user);
        $this->uploads->delete($organization->logo_path);
        $organization->forceFill(['logo_path' => null])->save();

        $this->auditLogger->log(
            action: AuditAction::SettingsLogoDeleted,
            actor: $user,
            subject: $organization,
            organizationId: $organization->id,
            request: $request,
        );

        return ApiResponse::success(
            $this->settingsService->getForOrganization($organization->fresh()),
            'Organization logo removed successfully.',
        );
    }

    private function resolveOrganization(User $user): Organization
    {
        $organization = $this->orgContext->organization() ?? $user->organization;

        if (! $organization && $user->isSuperAdmin()) {
            $organization = Organization::query()->orderBy('id')->first();
        }

        abort_if(! $organization, 404, 'No organization is available to manage settings for.');

        return $organization;
    }
}
