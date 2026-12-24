<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // MySQL unique indexes treat NULL values as distinct. Normalize the
        // platform scope so global roles receive the same uniqueness guarantee.
        $duplicates = DB::table('roles')->selectRaw('COALESCE(organization_id, 0) AS scope_key, name, guard_name, COUNT(*) AS total')
            ->groupByRaw('COALESCE(organization_id, 0), name, guard_name')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Duplicate role scopes require manual reconciliation; no records have been changed.');
        }
        Schema::table('roles', function (Blueprint $table) {
            $table->unsignedBigInteger('organization_scope_key')->storedAs('COALESCE(organization_id, 0)');
            $table->unique(['organization_scope_key', 'name', 'guard_name'], 'roles_scope_name_guard_unique');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropUnique('roles_scope_name_guard_unique');
            $table->dropColumn('organization_scope_key');
        });
    }
};
