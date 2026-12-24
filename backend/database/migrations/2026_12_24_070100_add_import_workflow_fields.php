<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('lead_import_batches', function(Blueprint $table){ $table->unsignedInteger('updated_rows')->default(0)->after('imported_rows'); $table->string('temp_path')->nullable()->after('status'); $table->json('mapping')->nullable()->after('temp_path'); }); }
    public function down(): void { Schema::table('lead_import_batches', function(Blueprint $table){ $table->dropColumn(['updated_rows','temp_path','mapping']); }); }
};
