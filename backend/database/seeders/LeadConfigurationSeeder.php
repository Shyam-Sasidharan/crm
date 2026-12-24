<?php

namespace Database\Seeders;

use App\Models\LeadDisqualificationReason;
use App\Models\LeadInterest;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class LeadConfigurationSeeder extends Seeder
{
    public function run(): void
    {
        $organizations = Organization::query()->pluck('id');
        $sources = ['Facebook Ads','Instagram Ads','Meta Lead Forms','Facebook Organic','Instagram Organic','Website Enquiry','Google Search','Google Ads','WhatsApp','Phone Enquiry','Email Enquiry','Customer Referral','Business Referral','LinkedIn','Direct Walk-in','Cold Calling','Google Sheets','Excel Import','Manual Entry','Other'];
        $statuses = [['New','new','new',true],['Assigned','assigned','open',false],['Contacted','contacted','open',false],['Not Reachable','not-reachable','open',false],['No Response','no-response','open',false],['Callback Requested','callback-requested','open',false],['Interested','interested','open',false],['Requirement Collected','requirement-collected','open',false],['Qualified','qualified','qualified',false],['On Hold','on-hold','on_hold',false],['Not Interested','not-interested','disqualified',false],['Invalid Lead','invalid-lead','disqualified',false],['Disqualified','disqualified','disqualified',false]];
        $interests = ['Custom Software Development','CRM Software','ERP Software','HRMS Software','SaaS Products','Web Application Development','Website Development','Mobile Application Development','Software Maintenance and Support','Digital Marketing','Meta Ads and Performance Marketing','Lead Generation Services','Other'];
        $reasons = ['No budget','No requirement','Duplicate lead','Invalid contact','Competitor selected','Timeline not suitable','Other'];
        foreach ($organizations as $organizationId) {
            foreach ($sources as $index => $name) LeadSource::query()->updateOrCreate(['organization_id'=>$organizationId,'slug'=>Str::slug($name)], ['name'=>$name,'source_type'=>str_contains(strtolower($name),'import')?'import':'manual','is_active'=>true,'sort_order'=>$index]);
            foreach ($statuses as $index => [$name,$slug,$category,$default]) LeadStatus::query()->updateOrCreate(['organization_id'=>$organizationId,'slug'=>$slug], ['name'=>$name,'lifecycle_category'=>$category,'is_default'=>$default,'is_system'=>true,'is_active'=>true,'sort_order'=>$index]);
            foreach ($interests as $index => $name) LeadInterest::query()->updateOrCreate(['organization_id'=>$organizationId,'slug'=>Str::slug($name)], ['name'=>$name,'is_active'=>true,'sort_order'=>$index]);
            foreach ($reasons as $index => $name) LeadDisqualificationReason::query()->updateOrCreate(['organization_id'=>$organizationId,'slug'=>Str::slug($name)], ['name'=>$name,'is_active'=>true,'sort_order'=>$index]);
        }
    }
}
