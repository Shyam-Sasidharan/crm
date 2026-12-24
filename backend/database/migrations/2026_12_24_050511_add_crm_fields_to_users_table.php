<?php

use App\Enums\UserStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')
                ->nullable()
                ->after('id')
                ->constrained('organizations')
                ->restrictOnDelete();
            $table->string('phone', 50)->nullable()->after('email')->index();
            $table->string('avatar_path')->nullable()->after('password');
            $table->string('status', 30)->default(UserStatus::Active->value)->after('avatar_path')->index();
            $table->string('invitation_token_hash', 64)->nullable()->after('status')->index();
            $table->timestamp('invitation_sent_at')->nullable()->after('invitation_token_hash');
            $table->timestamp('invitation_expires_at')->nullable()->after('invitation_sent_at');
            $table->timestamp('last_login_at')->nullable()->after('email_verified_at')->index();

            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'status']);
            $table->dropIndex(['organization_id', 'created_at']);
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn([
                'phone',
                'avatar_path',
                'status',
                'invitation_token_hash',
                'invitation_sent_at',
                'invitation_expires_at',
                'last_login_at',
            ]);
        });
    }
};
