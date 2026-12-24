<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $config = function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->string('color', 20)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'sort_order']);
        };

        Schema::create('lead_sources', function (Blueprint $table) use ($config): void {
            $config($table);
            $table->string('source_type', 40)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('lead_statuses', function (Blueprint $table) use ($config): void {
            $config($table);
            $table->string('lifecycle_category', 30)->default('open');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_system')->default(false);
        });

        Schema::create('lead_interests', function (Blueprint $table) use ($config): void {
            $config($table);
        });

        Schema::create('lead_disqualification_reasons', function (Blueprint $table) use ($config): void {
            $config($table);
        });

        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('lead_number', 32);
            $table->string('first_name', 120)->nullable();
            $table->string('last_name', 120)->nullable();
            $table->string('display_name', 240);
            $table->string('company_name', 180)->nullable();
            $table->string('designation', 160)->nullable();
            $table->string('email')->nullable();
            $table->string('normalized_email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('normalized_phone', 50)->nullable();
            $table->string('alternate_phone', 50)->nullable();
            $table->string('whatsapp_number', 50)->nullable();
            $table->string('website')->nullable();
            $table->string('business_type', 120)->nullable();
            $table->string('industry', 120)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('state', 120)->nullable();
            $table->string('country_code', 3)->nullable();
            $table->string('postal_code', 30)->nullable();
            $table->string('preferred_language', 20)->nullable();
            $table->string('preferred_contact_method', 30)->nullable();
            $table->foreignId('lead_source_id')->constrained('lead_sources')->restrictOnDelete();
            $table->foreignId('lead_status_id')->constrained('lead_statuses')->restrictOnDelete();
            $table->string('priority', 20)->default('medium')->index();
            $table->string('interest_level', 20)->default('unknown')->index();
            $table->unsignedTinyInteger('qualification_score')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('requirement_summary')->nullable();
            $table->decimal('estimated_budget_min', 15, 2)->nullable();
            $table->decimal('estimated_budget_max', 15, 2)->nullable();
            $table->string('budget_currency', 3)->nullable();
            $table->date('expected_start_date')->nullable();
            $table->date('expected_completion_date')->nullable();
            $table->string('decision_maker', 180)->nullable();
            $table->string('external_source', 80)->nullable();
            $table->string('external_lead_id', 180)->nullable();
            $table->timestamp('first_contacted_at')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->foreignId('disqualification_reason_id')->nullable()->constrained('lead_disqualification_reasons')->nullOnDelete();
            $table->text('disqualification_notes')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'lead_number']);
            $table->unique(['organization_id', 'external_source', 'external_lead_id']);
            $table->index(['organization_id', 'lead_status_id', 'archived_at']);
            $table->index(['organization_id', 'assigned_to', 'archived_at']);
            $table->index(['organization_id', 'normalized_email']);
            $table->index(['organization_id', 'normalized_phone']);
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('lead_interest_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_interest_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['lead_id', 'lead_interest_id']);
            $table->index(['organization_id', 'lead_id']);
        });

        Schema::create('lead_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('previous_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assignment_reason', 500)->nullable();
            $table->timestamp('assigned_at');
            $table->index(['organization_id', 'lead_id', 'assigned_at']);
        });

        Schema::create('lead_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('previous_status_id')->nullable()->constrained('lead_statuses')->nullOnDelete();
            $table->foreignId('new_status_id')->constrained('lead_statuses')->restrictOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('created_at');
            $table->index(['organization_id', 'lead_id', 'created_at']);
        });

        Schema::create('lead_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('content');
            $table->timestamps();
            $table->index(['organization_id', 'lead_id', 'created_at']);
        });

        Schema::create('lead_source_metadata', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 80)->nullable();
            $table->string('campaign_id', 180)->nullable();
            $table->string('campaign_name', 180)->nullable();
            $table->string('ad_set_id', 180)->nullable();
            $table->string('ad_set_name', 180)->nullable();
            $table->string('ad_id', 180)->nullable();
            $table->string('ad_name', 180)->nullable();
            $table->string('form_id', 180)->nullable();
            $table->string('form_name', 180)->nullable();
            $table->timestamp('original_submission_at')->nullable();
            $table->string('utm_source', 180)->nullable();
            $table->string('utm_medium', 180)->nullable();
            $table->string('utm_campaign', 180)->nullable();
            $table->string('utm_content', 180)->nullable();
            $table->string('utm_term', 180)->nullable();
            $table->string('attribution_type', 30)->nullable();
            $table->json('sanitized_metadata')->nullable();
            $table->timestamps();
            $table->unique('lead_id');
            $table->index(['organization_id', 'platform']);
        });

        Schema::create('lead_import_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('imported_by')->constrained('users')->restrictOnDelete();
            $table->string('original_filename', 255);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->string('status', 30)->default('pending');
            $table->text('error_summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });

        Schema::create('lead_import_errors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('import_batch_id')->constrained('lead_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->text('error_message');
            $table->json('sanitized_row_data')->nullable();
            $table->timestamp('created_at');
            $table->index(['organization_id', 'import_batch_id']);
        });

        Schema::create('lead_contact_outcomes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('outcome', 40);
            $table->text('notes')->nullable();
            $table->timestamp('contacted_at');
            $table->timestamps();
            $table->index(['organization_id', 'lead_id', 'contacted_at']);
        });
    }

    public function down(): void
    {
        foreach (['lead_contact_outcomes', 'lead_import_errors', 'lead_import_batches', 'lead_source_metadata', 'lead_notes', 'lead_status_history', 'lead_assignments', 'lead_interest_assignments', 'leads', 'lead_disqualification_reasons', 'lead_interests', 'lead_statuses', 'lead_sources'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
