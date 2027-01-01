<?php

declare(strict_types=1);

/*
 | zekini/restore-from-prod (standards docs/backup-and-restore.md section 3): the scrubbed developer snapshot the
 | weekly restore proof publishes. Only what differs from the package's own defaults, which are merged in.
 |
 | `tables` decides what happens to every table. A table in none of the three groups fails
 | tests/Feature/ScrubCoversEveryTableTest.php, so the failure lands on the migration that added it.
 */

$none = static fn(string $why): array => ['none' => $why];
$truncate = ['truncate' => true];

return [
    // The bucket the nightly archives are shipped to; the snapshot goes under dev-snapshots/ in it.
    'disk' => env('RESTORE_FROM_PROD_DISK', 's3'),

    // The pre-created restore_check_propertytrail database. Blank means the proof cannot run, and says so.
    'scratch_database' => env('DB_RESTORE_CHECK_DATABASE', ''),

    'download' => [
        'source' => env('RESTORE_FROM_PROD_SOURCE', 'disk'),
        'disk' => env('RESTORE_FROM_PROD_DOWNLOAD_DISK') ?: null,
        'prefix' => env('RESTORE_FROM_PROD_DOWNLOAD_PREFIX', 'dev-snapshots'),
    ],

    'reencrypt_placeholders' => [
        'capture_links' => [
            'token_encrypted' => 'scrubbed-token-%d',
            'sent_email' => 'user%d@example.test',
            'sent_phone' => '+27000%06d',
        ],
        'capture_reminders' => [
            'push_opt_in_url' => 'https://example.test/push/%d',
            'fallback_recipient' => 'user%d@example.test',
        ],
        'register_tenants' => [
            'email' => 'user%d@example.test',
            'phone' => '+27000%06d',
        ],
    ],

    'tables' => [
        // People and their accounts.
        'users' => ['columns' => [
            'name' => 'name',
            'email' => 'email',
            'password' => 'password_hash',
            'two_factor_secret' => 'nulled',
            'two_factor_recovery_codes' => 'nulled',
            'google_id' => 'nulled',
            'sso_subject' => 'nulled',
            'remember_token' => 'nulled',
        ]],
        'terms_acceptances' => ['columns' => ['ip_address' => 'ip_address', 'user_agent' => 'user_agent']],
        'auth_events' => ['columns' => ['ip' => 'ip_address', 'user_agent' => 'user_agent']],
        'organisation_invitations' => ['columns' => ['email' => 'email', 'token_hash' => 'token']],
        'pilot_enquiries' => ['columns' => [
            'name' => 'name',
            'email' => 'email',
            'company' => 'redacted',
            'message' => 'free_text',
        ]],

        // Customers and what they own. A property's name is usually its address.
        'organisations' => ['columns' => [
            'name' => 'reference',
            'slug' => 'slug',
            'settings' => 'empty_json',
            'accounting_customer_id' => 'reference',
        ]],
        'sites' => ['columns' => ['name' => 'reference']],
        'properties' => ['columns' => [
            'name' => 'reference',
            'address_line_1' => 'address',
            'address_line_2' => 'nulled',
            'notes' => 'free_text',
            'owning_entity_name' => 'name',
            'owning_entity_registration_number' => 'reference',
        ]],
        'areas_rooms' => ['columns' => ['notes' => 'free_text']],
        'subscriptions' => ['columns' => [
            'external_customer_id' => 'reference',
            'external_subscription_id' => 'reference',
        ]],

        // Tenants and their leases.
        'leases' => ['columns' => ['tenant_name' => 'name', 'lease_reference' => 'reference']],
        'register_tenants' => ['columns' => ['name' => 'name', 'email' => 'reencrypt', 'phone' => 'reencrypt']],
        'inspection_contacts' => ['columns' => ['email' => 'email', 'phone' => 'phone']],

        // What people wrote, signed and photographed.
        'inspections' => ['columns' => ['overall_notes' => 'free_text']],
        'inspection_items' => ['columns' => ['note' => 'free_text']],
        'inspection_signatures' => ['columns' => [
            'signer_name' => 'name',
            'signature_image' => 'redacted',
            'signer_ip' => 'ip_address',
        ]],
        'capture_links' => ['columns' => [
            'token_hash' => 'token',
            'token_encrypted' => 'reencrypt',
            'sent_email' => 'reencrypt',
            'sent_phone' => 'reencrypt',
        ]],
        'capture_reminders' => ['columns' => [
            'push_link_id' => 'token',
            'push_opt_in_url' => 'reencrypt',
            'fallback_recipient' => 'reencrypt',
        ]],
        'capture_selfies' => ['columns' => ['storage_path' => 'redacted']],
        'capture_sign_offs' => ['columns' => [
            'signer_name' => 'name',
            'signature_image' => 'redacted',
            'content' => 'empty_json',
            'comment' => 'free_text',
            'signer_ip' => 'ip_address',
            'user_agent' => 'user_agent',
        ]],
        'capture_countersignatures' => ['columns' => ['signer_name' => 'name', 'signature_image' => 'redacted']],
        'capture_issues' => ['columns' => ['note' => 'free_text']],
        'capture_issue_events' => ['columns' => ['note' => 'free_text']],
        'capture_issue_progress' => ['columns' => ['note' => 'free_text']],
        'capture_issue_responses' => ['columns' => ['note' => 'free_text']],
        'capture_record_items' => ['columns' => ['note' => 'free_text']],
        'shared_condition_photos' => ['columns' => [
            'description' => 'free_text',
            'tenant_response_note' => 'free_text',
        ]],
        'ai_review_flags' => ['columns' => ['concern' => 'free_text', 'request_note' => 'free_text']],
        'evidence_records' => ['columns' => ['file_name' => 'redacted']],
        'audit_logs' => ['columns' => ['old_values' => 'empty_json', 'new_values' => 'empty_json']],
        'deliveries' => ['columns' => ['recipient' => 'redacted', 'last_error' => 'free_text']],

        // Links other people hold, and who opened them.
        'report_links' => ['columns' => ['token_hash' => 'token']],
        'signing_tokens' => ['columns' => ['token_hash' => 'token']],
        'report_access_logs' => ['columns' => ['ip' => 'ip_address']],
        'signing_access_logs' => ['columns' => ['ip' => 'ip_address']],

        // Dashboards (zekini/wallboard). A share link and its passcode are credentials; the seats identify screens.
        'wallboard_dashboards' => ['columns' => [
            'share_channel' => 'nulled',
            'share_token' => 'nulled',
            'share_passcode_hash' => 'nulled',
            'share_seats' => 'nulled',
        ]],
        'wallboard_rules' => ['columns' => ['action_value' => 'free_text']],

        // The rows themselves are the liability.
        'wallboard_pairings' => $truncate,
        // Who a copy may send to is decided on that copy; it starts with nobody.
        'outbound_testers' => $truncate,
        'sessions' => $truncate,
        'password_reset_tokens' => $truncate,
        'personal_access_tokens' => $truncate,
        'trusted_devices' => $truncate,
        'fleet_sso_unlinked_accounts' => $truncate,
        'capture_passkeys' => $truncate,
        'billing_event_outboxes' => $truncate,
        'billing_webhook_events' => $truncate,
        'jobs' => $truncate,
        'job_batches' => $truncate,
        'failed_jobs' => $truncate,
        'cache' => $truncate,
        'cache_locks' => $truncate,

        // Looked at: structure, counts and settings, nothing about a person.
        'migrations' => $none('The list of migrations that have run.'),
        'organisation_user' => $none('Which user belongs to which organisation, by id, and the role.'),
        'property_user' => $none('Which user may see which property, by id, and the role.'),
        'lease_areas' => $none('Which rooms a lease covers, by id.'),
        'register_links' => $none('Ids that tie a local record to its register record.'),
        'usage_records' => $none('Counts of billable actions per organisation.'),
        'inspection_templates' => $none('Room checklists an organisation set up.'),
        'inspection_template_items' => $none('The lines of those checklists.'),
        'inspection_sections' => $none('Room titles and their order within an inspection.'),
        'inspection_reports' => $none(
            'Report numbers, file hashes and storage paths; the files are not in the snapshot.',
        ),
        'property_inventory_items' => $none('Expected fittings per room, such as two keys.'),
        'capture_room_ratings' => $none('A condition rating per room.'),
        'evidence_links' => $none('Which photo belongs to which room and step, by id.'),
        'step_counts' => $none('Totals for each step and day, nobody in them.'),
        'wallboard_panes' => $none('Which figure a dashboard pane shows and how it is drawn.'),
        'wallboard_dashboard_entries' => $none('Where each pane sits on a dashboard, by id.'),
    ],

    // What the column rules cannot express: where a home is, and a second factor nobody could pass.
    'after' => [
        'UPDATE properties SET gps_latitude = NULL, gps_longitude = NULL',
        'UPDATE evidence_records SET gps_latitude = NULL, gps_longitude = NULL',
        'UPDATE users SET two_factor_confirmed_at = NULL',
    ],
];
