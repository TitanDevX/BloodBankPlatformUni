<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SyntheticDomainSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Synthetic fixtures are limited to local/testing.');
        }
        $data = json_decode(<<<'JSON'
{
  "blood_banks": [
    {
      "id": 1,
      "public_id": "SYN-blood_banks-A",
      "display_name": "Synthetic blood_banks A",
      "address": "Synthetic test location A",
      "contact_phone": null,
      "contact_email": null,
      "latitude": 33.5,
      "longitude": 36.3,
      "active": true
    },
    {
      "id": 2,
      "public_id": "SYN-blood_banks-B",
      "display_name": "Synthetic blood_banks B",
      "address": "Synthetic test location A",
      "contact_phone": null,
      "contact_email": null,
      "latitude": 33.5,
      "longitude": 36.3,
      "active": true
    }
  ],
  "hospitals": [
    {
      "id": 1,
      "public_id": "SYN-hospitals-A",
      "display_name": "Synthetic hospitals A",
      "address": "Synthetic test location A",
      "contact_phone": null,
      "contact_email": null,
      "latitude": 33.5,
      "longitude": 36.3,
      "active": true
    },
    {
      "id": 2,
      "public_id": "SYN-hospitals-B",
      "display_name": "Synthetic hospitals B",
      "address": "Synthetic test location A",
      "contact_phone": null,
      "contact_email": null,
      "latitude": 33.5,
      "longitude": 36.3,
      "active": true
    }
  ],
  "staff_accounts": [
    {
      "id": 1,
      "name": "Synthetic network_administrator",
      "email": "network_administrator@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 2,
      "name": "Synthetic bank_hrm",
      "email": "bank_hrm@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 3,
      "name": "Synthetic bank_administrator",
      "email": "bank_administrator@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 4,
      "name": "Synthetic receptionist",
      "email": "receptionist@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 5,
      "name": "Synthetic donor_screener",
      "email": "donor_screener@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 6,
      "name": "Synthetic collection_staff",
      "email": "collection_staff@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 7,
      "name": "Synthetic processing_technician",
      "email": "processing_technician@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 8,
      "name": "Synthetic laboratory_technician",
      "email": "laboratory_technician@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 9,
      "name": "Synthetic inventory_staff",
      "email": "inventory_staff@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 10,
      "name": "Synthetic hospital_staff",
      "email": "hospital_staff@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 11,
      "name": "Synthetic laboratory technician alternate",
      "email": "laboratory_technician_alternate@example.invalid",
      "password_hash": "__HASH__",
      "active": true,
      "created_at": "2026-11-07 00:00:00"
    }
  ],
  "roles": [
    {
      "id": 1,
      "code": "network_administrator",
      "display_name": "Network Administrator",
      "scope": "system"
    },
    {
      "id": 2,
      "code": "bank_hrm",
      "display_name": "Bank Hrm",
      "scope": "bank"
    },
    {
      "id": 3,
      "code": "bank_administrator",
      "display_name": "Bank Administrator",
      "scope": "bank"
    },
    {
      "id": 4,
      "code": "receptionist",
      "display_name": "Receptionist",
      "scope": "bank"
    },
    {
      "id": 5,
      "code": "donor_screener",
      "display_name": "Donor Screener",
      "scope": "bank"
    },
    {
      "id": 6,
      "code": "collection_staff",
      "display_name": "Collection Staff",
      "scope": "bank"
    },
    {
      "id": 7,
      "code": "processing_technician",
      "display_name": "Processing Technician",
      "scope": "bank"
    },
    {
      "id": 8,
      "code": "laboratory_technician",
      "display_name": "Laboratory Technician",
      "scope": "bank"
    },
    {
      "id": 9,
      "code": "inventory_staff",
      "display_name": "Inventory Staff",
      "scope": "bank"
    },
    {
      "id": 10,
      "code": "hospital_staff",
      "display_name": "Hospital Staff",
      "scope": "hospital"
    }
  ],
  "staff_assignments": [
    {
      "id": 1,
      "staff_account_id": 1,
      "role_id": 1,
      "scope": "system",
      "blood_bank_id": null,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 2,
      "staff_account_id": 2,
      "role_id": 2,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 3,
      "staff_account_id": 3,
      "role_id": 3,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 4,
      "staff_account_id": 4,
      "role_id": 4,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 5,
      "staff_account_id": 5,
      "role_id": 5,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 6,
      "staff_account_id": 6,
      "role_id": 6,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 7,
      "staff_account_id": 7,
      "role_id": 7,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 8,
      "staff_account_id": 8,
      "role_id": 8,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 9,
      "staff_account_id": 9,
      "role_id": 9,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 10,
      "staff_account_id": 10,
      "role_id": 10,
      "scope": "hospital",
      "blood_bank_id": null,
      "hospital_id": 1,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 11,
      "staff_account_id": 11,
      "role_id": 8,
      "scope": "bank",
      "blood_bank_id": 1,
      "hospital_id": null,
      "assigned_by_staff_id": 3,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": null,
      "removed_at": null
    },
    {
      "id": 11,
      "staff_account_id": 4,
      "role_id": 4,
      "scope": "bank",
      "blood_bank_id": 2,
      "hospital_id": null,
      "assigned_by_staff_id": 1,
      "assigned_at": "2026-11-07 00:00:00",
      "removed_by_staff_id": 1,
      "removed_at": "2026-11-07 01:00:00"
    }
  ],
  "donor_profiles": [
    {
      "id": 1,
      "donor_reference": "SYN-DONOR-1",
      "full_name": "Synthetic Repeat Donor",
      "date_of_birth": "1990-01-01",
      "national_id": null,
      "phone": "SYNTHETIC-NOT-A-PHONE",
      "address": null,
      "created_at": "2026-11-07 00:00:00"
    },
    {
      "id": 2,
      "donor_reference": "SYN-DONOR-2",
      "full_name": "Synthetic New Donor",
      "date_of_birth": "1990-01-01",
      "national_id": null,
      "phone": "SYNTHETIC-NOT-A-PHONE",
      "address": null,
      "created_at": "2026-11-07 00:00:00"
    }
  ],
  "donations": [
    {
      "id": 1,
      "donation_reference": "SYN-DONATION-1",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "Finalized",
      "registered_at": "2026-11-07 00:00:00"
    },
    {
      "id": 2,
      "donation_reference": "SYN-DONATION-2",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "Pending",
      "registered_at": "2026-11-07 00:00:00"
    },
    {
      "id": 3,
      "donation_reference": "SYN-DONATION-3",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "assessment_deferred",
      "registered_at": "2026-11-07 00:00:00"
    },
    {
      "id": 4,
      "donation_reference": "SYN-DONATION-4",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "Eligible",
      "registered_at": "2026-11-07 00:00:00"
    },
    {
      "id": 5,
      "donation_reference": "SYN-DONATION-5",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "Collecting",
      "registered_at": "2026-11-07 00:00:00"
    },
    {
      "id": 6,
      "donation_reference": "SYN-DONATION-6",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "collection_failed",
      "registered_at": "2026-11-07 00:00:00"
    },
    {
      "id": 7,
      "donation_reference": "SYN-DONATION-7",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "lab_failed",
      "registered_at": "2026-11-07 00:00:00"
    },
    {
      "id": 8,
      "donation_reference": "SYN-DONATION-8",
      "donor_profile_id": 1,
      "blood_bank_id": 1,
      "registered_by_staff_id": 4,
      "status": "quarantine",
      "registered_at": "2026-11-07 00:00:00"
    }
  ],
  "assessment_results": [
    {
      "id": 1,
      "donation_id": 1,
      "answers": "{}",
      "weight_kg": 70,
      "hemoglobin_g_dl": 14,
      "systolic_bp_mmhg": 120,
      "diastolic_bp_mmhg": 80,
      "pulse_bpm": 70,
      "temperature_c": 37,
      "final_decision": "Eligible",
      "deferral_type": null,
      "deferral_reason": null,
      "deferral_until": null,
      "assessed_by_staff_id": 5,
      "assessed_at": "2026-11-07 00:00:00"
    },
    {
      "id": 3,
      "donation_id": 3,
      "answers": "{}",
      "weight_kg": 70,
      "hemoglobin_g_dl": 14,
      "systolic_bp_mmhg": 120,
      "diastolic_bp_mmhg": 80,
      "pulse_bpm": 70,
      "temperature_c": 37,
      "final_decision": "Deferred",
      "deferral_type": "temporary",
      "deferral_reason": "Synthetic test-only deferral",
      "deferral_until": "2026-12-01",
      "assessed_by_staff_id": 5,
      "assessed_at": "2026-11-07 00:00:00"
    },
    {
      "id": 4,
      "donation_id": 4,
      "answers": "{}",
      "weight_kg": 70,
      "hemoglobin_g_dl": 14,
      "systolic_bp_mmhg": 120,
      "diastolic_bp_mmhg": 80,
      "pulse_bpm": 70,
      "temperature_c": 37,
      "final_decision": "Eligible",
      "deferral_type": null,
      "deferral_reason": null,
      "deferral_until": null,
      "assessed_by_staff_id": 5,
      "assessed_at": "2026-11-07 00:00:00"
    },
    {
      "id": 5,
      "donation_id": 5,
      "answers": "{}",
      "weight_kg": 70,
      "hemoglobin_g_dl": 14,
      "systolic_bp_mmhg": 120,
      "diastolic_bp_mmhg": 80,
      "pulse_bpm": 70,
      "temperature_c": 37,
      "final_decision": "Eligible",
      "deferral_type": null,
      "deferral_reason": null,
      "deferral_until": null,
      "assessed_by_staff_id": 5,
      "assessed_at": "2026-11-07 00:00:00"
    },
    {
      "id": 6,
      "donation_id": 6,
      "answers": "{}",
      "weight_kg": 70,
      "hemoglobin_g_dl": 14,
      "systolic_bp_mmhg": 120,
      "diastolic_bp_mmhg": 80,
      "pulse_bpm": 70,
      "temperature_c": 37,
      "final_decision": "Eligible",
      "deferral_type": null,
      "deferral_reason": null,
      "deferral_until": null,
      "assessed_by_staff_id": 5,
      "assessed_at": "2026-11-07 00:00:00"
    },
    {
      "id": 7,
      "donation_id": 7,
      "answers": "{}",
      "weight_kg": 70,
      "hemoglobin_g_dl": 14,
      "systolic_bp_mmhg": 120,
      "diastolic_bp_mmhg": 80,
      "pulse_bpm": 70,
      "temperature_c": 37,
      "final_decision": "Eligible",
      "deferral_type": null,
      "deferral_reason": null,
      "deferral_until": null,
      "assessed_by_staff_id": 5,
      "assessed_at": "2026-11-07 00:00:00"
    },
    {
      "id": 8,
      "donation_id": 8,
      "answers": "{}",
      "weight_kg": 70,
      "hemoglobin_g_dl": 14,
      "systolic_bp_mmhg": 120,
      "diastolic_bp_mmhg": 80,
      "pulse_bpm": 70,
      "temperature_c": 37,
      "final_decision": "Eligible",
      "deferral_type": null,
      "deferral_reason": null,
      "deferral_until": null,
      "assessed_by_staff_id": 5,
      "assessed_at": "2026-11-07 00:00:00"
    }
  ],
  "blood_units": [
    {
      "id": 1,
      "donation_id": 1,
      "bag_reference": "SYN-BAG-1",
      "volume_ml": 450,
      "collection_status": "Collected",
      "collection_fail_reason": null,
      "started_by_staff_id": 6,
      "started_at": "2026-11-07 00:00:00",
      "completed_by_staff_id": 6,
      "completed_at": "2026-11-07 00:20:00",
      "quarantined_at": "2026-11-07 00:20:00",
      "separation_outcome": "Successful",
      "separation_failure_reason": null,
      "separated_by_staff_id": 7,
      "separated_at": "2026-11-07 00:30:00"
    },
    {
      "id": 5,
      "donation_id": 5,
      "bag_reference": "SYN-BAG-5",
      "volume_ml": null,
      "collection_status": "Collecting",
      "collection_fail_reason": null,
      "started_by_staff_id": 6,
      "started_at": "2026-11-07 00:00:00",
      "completed_by_staff_id": null,
      "completed_at": null,
      "quarantined_at": null,
      "separation_outcome": null,
      "separation_failure_reason": null,
      "separated_by_staff_id": null,
      "separated_at": null
    },
    {
      "id": 6,
      "donation_id": 6,
      "bag_reference": "SYN-BAG-6",
      "volume_ml": null,
      "collection_status": "Failed",
      "collection_fail_reason": "Synthetic unsuccessful outcome",
      "started_by_staff_id": 6,
      "started_at": "2026-11-07 00:00:00",
      "completed_by_staff_id": 6,
      "completed_at": "2026-11-07 00:20:00",
      "quarantined_at": null,
      "separation_outcome": null,
      "separation_failure_reason": null,
      "separated_by_staff_id": null,
      "separated_at": null
    },
    {
      "id": 7,
      "donation_id": 7,
      "bag_reference": "SYN-BAG-7",
      "volume_ml": 450,
      "collection_status": "Collected",
      "collection_fail_reason": null,
      "started_by_staff_id": 6,
      "started_at": "2026-11-07 00:00:00",
      "completed_by_staff_id": 6,
      "completed_at": "2026-11-07 00:20:00",
      "quarantined_at": "2026-11-07 00:20:00",
      "separation_outcome": "Successful",
      "separation_failure_reason": null,
      "separated_by_staff_id": 7,
      "separated_at": "2026-11-07 00:30:00"
    },
    {
      "id": 8,
      "donation_id": 8,
      "bag_reference": "SYN-BAG-8",
      "volume_ml": 450,
      "collection_status": "Collected",
      "collection_fail_reason": null,
      "started_by_staff_id": 6,
      "started_at": "2026-11-07 00:00:00",
      "completed_by_staff_id": 6,
      "completed_at": "2026-11-07 00:20:00",
      "quarantined_at": "2026-11-07 00:20:00",
      "separation_outcome": "Successful",
      "separation_failure_reason": null,
      "separated_by_staff_id": 7,
      "separated_at": "2026-11-07 00:30:00"
    }
  ],
  "lab_test_results": [
    {
      "id": 1,
      "donation_id": 1,
      "results": "{}",
      "status": "Passed",
      "requires_follow_up": false,
      "follow_up_reason": null,
      "abo_group": "O",
      "rh_factor": "+",
      "failure_reason": null,
      "recorded_by_staff_id": 8,
      "completed_at": "2026-11-07 00:00:00"
    },
    {
      "id": 7,
      "donation_id": 7,
      "results": "{}",
      "status": "Failed",
      "requires_follow_up": false,
      "follow_up_reason": null,
      "abo_group": null,
      "rh_factor": null,
      "failure_reason": "Synthetic test failure",
      "recorded_by_staff_id": 8,
      "completed_at": "2026-11-07 00:00:00"
    }
  ],
  "blood_components": [
    {
      "id": 1,
      "component_reference": "SYN-COMP-1",
      "donation_id": 1,
      "blood_unit_id": 1,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": "O",
      "rh_factor": "+",
      "expires_at": "2030-01-01 00:00:00",
      "processing_decision": "accepted",
      "processed_at": "2026-11-07 00:00:00",
      "status": "Available",
      "created_at": "2026-11-07 00:00:00",
      "released_at": "2026-11-07 01:00:00"
    },
    {
      "id": 2,
      "component_reference": "SYN-COMP-2",
      "donation_id": 1,
      "blood_unit_id": 1,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": "O",
      "rh_factor": "+",
      "expires_at": "2030-01-01 00:00:00",
      "processing_decision": "accepted",
      "processed_at": "2026-11-07 00:00:00",
      "status": "Available",
      "created_at": "2026-11-07 00:00:00",
      "released_at": "2026-11-07 01:00:00"
    },
    {
      "id": 3,
      "component_reference": "SYN-COMP-3",
      "donation_id": 1,
      "blood_unit_id": 1,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": "O",
      "rh_factor": "+",
      "expires_at": "2030-01-01 00:00:00",
      "processing_decision": "accepted",
      "processed_at": "2026-11-07 00:00:00",
      "status": "Awaiting_tests",
      "created_at": "2026-11-07 00:00:00",
      "released_at": null
    },
    {
      "id": 4,
      "component_reference": "SYN-COMP-4",
      "donation_id": 1,
      "blood_unit_id": 1,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": "O",
      "rh_factor": "+",
      "expires_at": "2020-01-01 00:00:00",
      "processing_decision": "accepted",
      "processed_at": "2026-11-07 00:00:00",
      "status": "marked_for_disposal",
      "created_at": "2026-11-07 00:00:00",
      "released_at": null
    },
    {
      "id": 5,
      "component_reference": "SYN-COMP-5",
      "donation_id": 1,
      "blood_unit_id": 1,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": "O",
      "rh_factor": "+",
      "expires_at": "2030-01-01 00:00:00",
      "processing_decision": "accepted",
      "processed_at": "2026-11-07 00:00:00",
      "status": "allocated",
      "created_at": "2026-11-07 00:00:00",
      "released_at": "2026-11-07 01:00:00"
    },
    {
      "id": 6,
      "component_reference": "SYN-COMP-6",
      "donation_id": 1,
      "blood_unit_id": 1,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": "O",
      "rh_factor": "+",
      "expires_at": "2020-01-01 00:00:00",
      "processing_decision": "accepted",
      "processed_at": "2026-11-07 00:00:00",
      "status": "disposed",
      "created_at": "2026-11-07 00:00:00",
      "released_at": "2026-11-07 01:00:00"
    },
    {
      "id": 7,
      "component_reference": "SYN-COMP-7",
      "donation_id": 7,
      "blood_unit_id": 7,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": null,
      "rh_factor": null,
      "expires_at": "2030-01-01 00:00:00",
      "processing_decision": "accepted",
      "processed_at": "2026-11-07 00:00:00",
      "status": "marked_for_disposal",
      "created_at": "2026-11-07 00:00:00",
      "released_at": null
    },
    {
      "id": 8,
      "component_reference": "SYN-COMP-8",
      "donation_id": 1,
      "blood_unit_id": 1,
      "component_type": "synthetic-component",
      "volume_ml": 200,
      "abo_group": "O",
      "rh_factor": "+",
      "expires_at": "2030-01-01 00:00:00",
      "processing_decision": "rejected",
      "processed_at": "2026-11-07 00:00:00",
      "status": "marked_for_disposal",
      "created_at": "2026-11-07 00:00:00",
      "released_at": null
    }
  ],
  "requests": [
    {
      "id": 1,
      "request_reference": "SYN-REQUEST-1",
      "hospital_id": 1,
      "patient_reference": "synthetic-patient_reference",
      "submitted_by_staff_id": 10,
      "component_type": "synthetic-component",
      "abo_group": "O",
      "rh_factor": "+",
      "quantity_units": 2,
      "needed_by_at": "2026-11-07 00:00:00",
      "urgency": "synthetic-urgency",
      "delivery_location": "synthetic-delivery_location",
      "requester_contact": "synthetic-requester_contact",
      "status": "Pending",
      "submitted_at": "2026-11-07 00:00:00",
      "addressed_bank_id": 1,
      "matched_at": "2026-11-07 00:00:00",
      "matching_policy_version": "synthetic-matching_policy_version",
      "accepted_bank_id": null,
      "accepted_by_staff_id": null,
      "accepted_at": null,
      "rejected_by_staff_id": null,
      "rejected_at": null,
      "rejection_reason": null,
      "rejection_source": null
    },
    {
      "id": 2,
      "request_reference": "SYN-REQUEST-2",
      "hospital_id": 1,
      "patient_reference": "synthetic-patient_reference",
      "submitted_by_staff_id": 10,
      "component_type": "synthetic-component",
      "abo_group": "O",
      "rh_factor": "+",
      "quantity_units": 2,
      "needed_by_at": "2026-11-07 00:00:00",
      "urgency": "synthetic-urgency",
      "delivery_location": "synthetic-delivery_location",
      "requester_contact": "synthetic-requester_contact",
      "status": "Pending",
      "submitted_at": "2026-11-07 00:00:00",
      "addressed_bank_id": 1,
      "matched_at": "2026-11-07 00:00:00",
      "matching_policy_version": "synthetic-matching_policy_version",
      "accepted_bank_id": null,
      "accepted_by_staff_id": null,
      "accepted_at": null,
      "rejected_by_staff_id": null,
      "rejected_at": null,
      "rejection_reason": null,
      "rejection_source": null
    },
    {
      "id": 3,
      "request_reference": "SYN-REQUEST-3",
      "hospital_id": 1,
      "patient_reference": "synthetic-patient_reference",
      "submitted_by_staff_id": 10,
      "component_type": "synthetic-component",
      "abo_group": "O",
      "rh_factor": "+",
      "quantity_units": 1,
      "needed_by_at": "2026-11-07 00:00:00",
      "urgency": "synthetic-urgency",
      "delivery_location": "synthetic-delivery_location",
      "requester_contact": "synthetic-requester_contact",
      "status": "Accepted",
      "submitted_at": "2026-11-07 00:00:00",
      "addressed_bank_id": 1,
      "matched_at": "2026-11-07 00:00:00",
      "matching_policy_version": "synthetic-matching_policy_version",
      "accepted_bank_id": 1,
      "accepted_by_staff_id": 9,
      "accepted_at": "2026-11-07 01:00:00",
      "rejected_by_staff_id": null,
      "rejected_at": null,
      "rejection_reason": null,
      "rejection_source": null
    },
    {
      "id": 4,
      "request_reference": "SYN-REQUEST-4",
      "hospital_id": 1,
      "patient_reference": "synthetic-patient_reference",
      "submitted_by_staff_id": 10,
      "component_type": "synthetic-component",
      "abo_group": "O",
      "rh_factor": "+",
      "quantity_units": 2,
      "needed_by_at": "2026-11-07 00:00:00",
      "urgency": "synthetic-urgency",
      "delivery_location": "synthetic-delivery_location",
      "requester_contact": "synthetic-requester_contact",
      "status": "Rejected",
      "submitted_at": "2026-11-07 00:00:00",
      "addressed_bank_id": 1,
      "matched_at": "2026-11-07 00:00:00",
      "matching_policy_version": "synthetic-matching_policy_version",
      "accepted_bank_id": null,
      "accepted_by_staff_id": null,
      "accepted_at": null,
      "rejected_by_staff_id": 9,
      "rejected_at": "2026-11-07 01:00:00",
      "rejection_reason": "Synthetic rejection",
      "rejection_source": "manual"
    },
    {
      "id": 5,
      "request_reference": "SYN-REQUEST-5",
      "hospital_id": 1,
      "patient_reference": "synthetic-patient_reference",
      "submitted_by_staff_id": 10,
      "component_type": "synthetic-component",
      "abo_group": "O",
      "rh_factor": "+",
      "quantity_units": 2,
      "needed_by_at": "2026-11-07 00:00:00",
      "urgency": "synthetic-urgency",
      "delivery_location": "synthetic-delivery_location",
      "requester_contact": "synthetic-requester_contact",
      "status": "Rejected",
      "submitted_at": "2026-11-07 00:00:00",
      "addressed_bank_id": 1,
      "matched_at": "2026-11-07 00:00:00",
      "matching_policy_version": "synthetic-matching_policy_version",
      "accepted_bank_id": null,
      "accepted_by_staff_id": null,
      "accepted_at": null,
      "rejected_by_staff_id": null,
      "rejected_at": "2026-11-07 01:00:00",
      "rejection_reason": "Synthetic rejection",
      "rejection_source": "automatic"
    }
  ],
  "request_allocations": [
    {
      "id": 1,
      "request_id": 3,
      "blood_component_id": 5,
      "allocated_at": "2026-11-07 00:00:00"
    }
  ],
  "component_disposals": [
    {
      "id": 1,
      "blood_component_id": 6,
      "disposed_by_staff_id": 9,
      "reason": "Synthetic fixture disposal",
      "disposed_at": "2026-11-07 00:00:00"
    }
  ],
  "forecast_runs": [
    {
      "id": 1,
      "blood_bank_id": 1,
      "requested_by_staff_id": 3,
      "status": "succeeded",
      "idempotency_key": "synthetic-idempotency_key",
      "input_fingerprint": "synthetic-input_fingerprint",
      "requested_at": "2026-11-07 00:00:00",
      "started_at": null,
      "completed_at": "2026-11-07 01:00:00",
      "as_of": "2026-11-07 00:00:00",
      "timezone": "UTC",
      "history_start": "2026-01-01",
      "history_end": "2026-11-07",
      "data_complete_through": "2026-11-06",
      "forecast_start": "2026-11-07",
      "horizon_days": 1,
      "target_definition_version": "synthetic-target_definition_version",
      "dataset_version": "synthetic-test-only",
      "feature_version": "synthetic-feature_version",
      "attribution_version": "synthetic-attribution_version",
      "model_version": "synthetic-model_version",
      "model_artifact_reference": "synthetic-model_artifact_reference",
      "model_checksum": "synthetic-model_checksum",
      "snapshot_reference": "synthetic://test-only",
      "snapshot_checksum": "synthetic-test-only",
      "evaluation_report_reference": null,
      "parameters": "{}",
      "result_manifest": "{\"synthetic\":true}",
      "coverage": "[]",
      "quality_flags": "[\"synthetic-test-only\"]",
      "error_code": null,
      "error_message": null
    }
  ],
  "demand_forecasts": [
    {
      "id": 1,
      "forecast_run_id": 1,
      "component_type": "synthetic-component",
      "abo_group": "O",
      "rh_factor": "+",
      "forecast_date": "2026-11-07",
      "predicted_units": 2,
      "p10_units": null,
      "p50_units": null,
      "p90_units": null,
      "method": "synthetic-test-only",
      "result_status": "ok",
      "reason_code": null,
      "quality_flags": "[]",
      "generated_at": "2026-11-07 00:00:00"
    }
  ]
}
JSON, true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($data) {
            foreach ($data as $table => $rows) {
                foreach ($rows as $row) {
                    if (isset($row['password_hash'])) {
                        $row['password_hash'] = Hash::make(bin2hex(random_bytes(32)));
                        $row['active'] = false;
                    }
                    // Preserve IDs on repeat runs without overwriting historical records.
                    if (! DB::table($table)->where('id', $row['id'])->exists()) {
                        DB::table($table)->insert($row);
                    }
                }
            }
        });
    }
}
