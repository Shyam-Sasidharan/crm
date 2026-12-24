<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\PermissionRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can('permissions.view') || $actor->can('roles.view'), 403, 'You do not have permission to view permissions.');

        $isSuperAdmin = $actor->isSuperAdmin();
        $platformOnly = PermissionRegistry::platformOnlyPermissions();

        $groups = [];
        foreach (PermissionRegistry::groups() as $module => $meta) {
            $permissions = [];
            foreach ($meta['permissions'] as $name => $description) {
                if (! $isSuperAdmin && in_array($name, $platformOnly, true)) {
                    continue;
                }

                $permissions[] = [
                    'name' => $name,
                    'description' => $description,
                    'platform_only' => in_array($name, $platformOnly, true),
                ];
            }

            if (! empty($permissions)) {
                $groups[] = [
                    'module' => $module,
                    'label' => $meta['label'],
                    'description' => $meta['description'],
                    'permissions' => $permissions,
                ];
            }
        }

        return ApiResponse::success($groups, 'Permissions retrieved successfully.');
    }
}
