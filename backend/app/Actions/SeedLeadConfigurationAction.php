<?php

namespace App\Actions;

use App\Models\LeadDisqualificationReason;
use App\Models\LeadInterest;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use Illuminate\Support\Str;

/** Adds the default lead lists to an organization. Existing entries, including renamed or deactivated ones, are left alone. */
class SeedLeadConfigurationAction
{
    private const SOURCES = ['Facebook Ads', 'Instagram Ads', 'Meta Lead Forms', 'Facebook Organic', 'Instagram Organic', 'Website Enquiry', 'Google Search', 'Google Ads',
        'WhatsApp', 'Phone Enquiry', 'Email Enquiry', 'Customer Referral', 'Business Referral', 'LinkedIn', 'Direct Walk-in', 'Cold Calling', 'Google Sheets', 'Excel Import', 'Manual Entry', 'Other'];

    private const STATUSES = ['New' => 'new', 'Assigned' => 'open', 'Contacted' => 'open', 'Not Reachable' => 'open', 'No Response' => 'open', 'Callback Requested' => 'open',
        'Interested' => 'open', 'Requirement Collected' => 'open', 'Qualified' => 'qualified', 'On Hold' => 'on_hold', 'Not Interested' => 'disqualified',
        'Invalid Lead' => 'disqualified', 'Disqualified' => 'disqualified'];

    private const INTERESTS = ['Custom Software Development', 'CRM Software', 'ERP Software', 'HRMS Software', 'SaaS Products', 'Web Application Development', 'Website Development',
        'Mobile Application Development', 'Software Maintenance and Support', 'Digital Marketing', 'Meta Ads and Performance Marketing', 'Lead Generation Services', 'Other'];

    private const REASONS = ['No budget', 'No requirement', 'Duplicate lead', 'Invalid contact', 'Competitor selected', 'Timeline not suitable', 'Other'];

    public function execute(int $organizationId): void
    {
        foreach (self::SOURCES as $order => $name) {
            LeadSource::query()->firstOrCreate(['organization_id' => $organizationId, 'slug' => Str::slug($name)],
                ['name' => $name, 'source_type' => str_contains(strtolower($name), 'import') ? 'import' : 'manual', 'is_active' => true, 'sort_order' => $order]);
        }
        $hasDefault = LeadStatus::query()->where('organization_id', $organizationId)->where('is_default', true)->exists();
        $order = 0;
        foreach (self::STATUSES as $name => $category) {
            LeadStatus::query()->firstOrCreate(['organization_id' => $organizationId, 'slug' => Str::slug($name)],
                ['name' => $name, 'lifecycle_category' => $category, 'is_default' => $category === 'new' && ! $hasDefault, 'is_system' => true, 'is_active' => true, 'sort_order' => $order++]);
        }
        foreach (self::INTERESTS as $order => $name) {
            LeadInterest::query()->firstOrCreate(['organization_id' => $organizationId, 'slug' => Str::slug($name)], ['name' => $name, 'is_active' => true, 'sort_order' => $order]);
        }
        foreach (self::REASONS as $order => $name) {
            LeadDisqualificationReason::query()->firstOrCreate(['organization_id' => $organizationId, 'slug' => Str::slug($name)], ['name' => $name, 'is_active' => true, 'sort_order' => $order]);
        }
    }
}
