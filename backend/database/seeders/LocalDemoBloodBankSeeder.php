<?php

namespace Database\Seeders;

use App\Models\BloodBank;
use App\Models\Donation;
use App\Models\Hospital;
use App\Models\StaffAccount;
use App\Modules\Accounts\Business\LocalAccounts;
use App\Modules\Analytics\DataAccess\ForecastDemandHistory;
use App\Modules\Donations\Business\ComponentExpiry;
use App\Modules\Inventory\Business\StockEligibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalDemoBloodBankSeeder extends Seeder
{
    private const PROFILES = [
        'packed_red_cells' => ['red_cells_35d', 250],
        'platelets' => ['platelets_5d', 55],
        'fresh_frozen_plasma' => ['fresh_frozen_plasma_1y', 130],
    ];

    public function run(): void
    {
        $this->call(LocalDemoAccountsSeeder::class);
        $today = CarbonImmutable::now('Asia/Damascus')->startOfDay();

        DB::transaction(function () use ($today) {
            $bank = BloodBank::where('public_id', LocalAccounts::BANK)->lockForUpdate()->firstOrFail();
            $hospital = Hospital::where('public_id', LocalAccounts::HOSPITAL)->firstOrFail();
            if (! $bank->active || ! $hospital->active) {
                throw new RuntimeException('Sample data requires the active local demo bank and hospital.');
            }
            $staff = StaffAccount::whereIn('email', LocalDemoAccountsSeeder::EMAILS)->pluck('id', 'email');
            $staffIds = array_map(fn ($email) => $staff->get($email), LocalDemoAccountsSeeder::EMAILS);
            $requests = [];
            foreach (['O', 'A', 'B', 'AB'] as $groupIndex => $group) {
                foreach (['+', '-'] as $rhIndex => $rh) {
                    $this->donation($bank->id, $staffIds, $today, $group, $rh);
                    foreach (array_keys(self::PROFILES) as $componentIndex => $component) {
                        $series = ['component_type' => $component, 'abo_group' => $group, 'rh_factor' => $rh];
                        for ($offset = 30; $offset >= 1; $offset--) {
                            $day = $today->subDays($offset);
                            $submitted = $day->addHours(10)->utc();
                            $reference = ForecastDemandHistory::demoReference($series, $day);
                            $requests[] = $series + [
                                'request_reference' => $reference, 'hospital_id' => $hospital->id,
                                'patient_reference' => $reference, 'submitted_by_staff_id' => $staffIds['hospital_staff'],
                                'quantity_units' => 1 + ($day->dayOfYear + 2 * $day->dayOfWeek + $groupIndex + $rhIndex + $componentIndex) % 4,
                                'needed_by_at' => $submitted->addDays(2), 'urgency' => 'Routine',
                                'delivery_location' => $hospital->display_name, 'requester_contact' => 'local-demo@example.invalid',
                                'status' => 'Rejected', 'submitted_at' => $submitted,
                                'addressed_bank_id' => $bank->id, 'matched_at' => $submitted,
                                'matching_policy_version' => 'local-demo-v1',
                                'rejected_at' => $submitted->addHour(),
                                'rejected_by_staff_id' => $staffIds['inventory_staff'],
                                'rejection_reason' => 'Synthetic historical request',
                                'rejection_source' => 'manual',
                            ];
                        }
                    }
                }
            }

            // Preserve any fixture requests that have already been acted on.
            $existing = DB::table('requests')->whereIn('request_reference', array_column($requests, 'request_reference'))
                ->pluck('request_reference')->flip();
            $new = array_filter($requests, fn ($row) => ! $existing->has($row['request_reference']));
            foreach (array_chunk($new, 120) as $chunk) {
                DB::table('requests')->insert($chunk);
            }
        }, 3);
    }

    private function donation(int $bank, array $staff, CarbonImmutable $today, string $group, string $rh): void
    {
        $suffix = $today->format('Ymd').'-'.$group.($rh === '+' ? 'P' : 'N');
        $reference = 'DEMO-DONATION-'.$suffix;
        if (DB::table('donations')->where('donation_reference', $reference)->exists()) {
            return;
        }

        $registered = $today->subDay()->addHours(14)->utc();
        $collection = $registered->addMinutes(30);
        $release = $registered->addHours(2);
        $donor = DB::table('donor_profiles')->insertGetId([
            'donor_reference' => 'DEMO-DONOR-'.$suffix, 'full_name' => "Sample Donor {$suffix}",
            'date_of_birth' => '1990-01-01', 'phone' => '0000000000', 'created_at' => $registered,
        ]);
        $donation = DB::table('donations')->insertGetId([
            'donation_reference' => $reference, 'donor_profile_id' => $donor, 'blood_bank_id' => $bank,
            'registered_by_staff_id' => $staff['receptionist'], 'status' => 'Collected', 'registered_at' => $registered,
        ]);
        DB::table('assessment_results')->insert([
            'donation_id' => $donation, 'answers' => '{"notes":"Synthetic demo assessment"}', 'weight_kg' => 70, 'hemoglobin_g_dl' => 14,
            'systolic_bp_mmhg' => 120, 'diastolic_bp_mmhg' => 80, 'pulse_bpm' => 72, 'temperature_c' => 36.7,
            'final_decision' => 'Eligible', 'assessed_by_staff_id' => $staff['donor_screener'],
            'assessed_at' => $registered->addMinutes(10),
        ]);
        $unit = DB::table('blood_units')->insertGetId([
            'donation_id' => $donation, 'bag_reference' => 'DEMO-BAG-'.$suffix, 'volume_ml' => 450,
            'collection_status' => 'Successful', 'started_by_staff_id' => $staff['collection_staff'],
            'started_at' => $collection->subMinutes(10), 'completed_by_staff_id' => $staff['collection_staff'],
            'completed_at' => $collection, 'quarantined_at' => $collection, 'separation_outcome' => 'Successful',
            'separated_by_staff_id' => $staff['processing_technician'], 'separated_at' => $collection->addMinutes(30),
        ]);
        $sample = DB::table('donation_samples')->insertGetId([
            'donation_id' => $donation, 'blood_unit_id' => $unit, 'blood_bank_id' => $bank,
            'sample_reference' => 'DEMO-SAMPLE-'.$suffix, 'recorded_by_staff_id' => $staff['collection_staff'],
            'recorded_at' => $collection,
        ]);
        $lab = DB::table('lab_test_results')->insertGetId([
            'donation_id' => $donation, 'results' => '{"hiv":"negative","hbv":"negative","hcv":"negative","syphilis":"negative"}',
            'status' => 'Passed', 'requires_follow_up' => false, 'abo_group' => $group, 'rh_factor' => $rh,
            'recorded_by_staff_id' => $staff['laboratory_technician'], 'recorded_at' => $release->subMinutes(10),
            'finalized_by_staff_id' => $staff['laboratory_technician'], 'finalized_at' => $release, 'completed_at' => $release,
        ]);
        DB::table('lab_test_result_samples')->insert([
            'lab_test_result_id' => $lab, 'donation_sample_id' => $sample, 'donation_id' => $donation,
        ]);
        foreach (self::PROFILES as $type => [$profile, $volume]) {
            DB::table('blood_components')->insert([
                'component_reference' => 'DEMO-COMPONENT-'.$suffix.'-'.$type, 'donation_id' => $donation,
                'blood_unit_id' => $unit, 'component_type' => $type, 'volume_ml' => $volume,
                'expires_at' => app(ComponentExpiry::class)->expiry($type, $profile, $collection),
                'expiry_rule_code' => $profile, 'processing_decision' => 'accepted',
                'processed_at' => $collection->addMinutes(30), 'created_at' => $collection->addMinutes(30),
                'status' => 'Quarantined',
            ]);
        }
        app(StockEligibility::class)->reevaluate(Donation::findOrFail($donation));
    }
}
