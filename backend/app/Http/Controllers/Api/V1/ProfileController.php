<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Common\UploadImageRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileUploadService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private readonly FileUploadService $uploads,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('profile.view'), 403, 'You do not have permission to view your profile.');

        $user->load(['organization', 'roles.permissions']);

        return ApiResponse::success(
            (new UserResource($user, true))->resolve(),
            'Profile retrieved successfully.',
        );
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $oldValues = $user->only(['name', 'phone']);
        $user->fill($data)->save();
        $user->load(['organization', 'roles.permissions']);

        $this->auditLogger->log(
            action: AuditAction::ProfileUpdated,
            actor: $user,
            subject: $user,
            oldValues: $oldValues,
            newValues: $user->only(['name', 'phone']),
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(
            (new UserResource($user, true))->resolve(),
            'Profile updated successfully.',
        );
    }

    public function uploadAvatar(UploadImageRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('profile.update'), 403, 'You do not have permission to update your avatar.');

        $path = $this->uploads->replaceImage($request->file('image'), 'avatars', $user->avatar_path);
        $user->forceFill(['avatar_path' => $path])->save();
        $user->load(['organization', 'roles.permissions']);

        $this->auditLogger->log(
            action: AuditAction::ProfileAvatarUpdated,
            actor: $user,
            subject: $user,
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(
            (new UserResource($user, true))->resolve(),
            'Profile image updated successfully.',
        );
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('profile.update'), 403, 'You do not have permission to remove your avatar.');

        $this->uploads->delete($user->avatar_path);
        $user->forceFill(['avatar_path' => null])->save();
        $user->load(['organization', 'roles.permissions']);

        $this->auditLogger->log(
            action: AuditAction::ProfileAvatarDeleted,
            actor: $user,
            subject: $user,
            organizationId: $user->organization_id,
            request: $request,
        );

        return ApiResponse::success(
            (new UserResource($user, true))->resolve(),
            'Profile image removed successfully.',
        );
    }
}
