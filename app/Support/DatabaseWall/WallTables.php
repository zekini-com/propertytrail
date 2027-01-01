<?php

declare(strict_types=1);

namespace App\Support\DatabaseWall;

use Zekini\DatabaseWall\Contracts\Tables;
use Zekini\DatabaseWall\Rule;

/** Every table has a decision here; DatabaseWallTest fails on a new one that has none. */
final class WallTables implements Tables
{
    /** The wallboard package keeps the organisation as text. */
    private const string WALLBOARD_CLIENT = 'client_id = any ({held}::text[])';

    /** @var list<string> tables that carry `organisation_id` */
    private const array OWN = [
        'ai_review_flags',
        'areas_rooms',
        'audit_logs',
        'billing_event_outboxes',
        'capture_countersignatures',
        'capture_issue_events',
        'capture_issue_progress',
        'capture_issue_responses',
        'capture_issues',
        'capture_links',
        'capture_passkeys',
        'capture_record_items',
        'capture_reminders',
        'capture_room_ratings',
        'capture_selfies',
        'capture_sign_offs',
        'deliveries',
        'evidence_links',
        'evidence_records',
        'inspection_contacts',
        'inspection_items',
        'inspection_reports',
        'inspection_sections',
        'inspection_signatures',
        'inspection_template_items',
        'inspection_templates',
        'inspections',
        'lease_areas',
        'leases',
        'organisation_invitations',
        'organisation_user',
        'properties',
        'property_inventory_items',
        'property_user',
        'register_links',
        'register_tenants',
        // A refused attempt names no organisation: only the public link itself writes it, and nobody held reads it.
        'report_access_logs',
        'report_links',
        'shared_condition_photos',
        'signing_access_logs',
        'signing_tokens',
        'sites',
        'subscriptions',
        'usage_records',
    ];

    public function covered(): array
    {
        return [
            ...array_fill_keys(self::OWN, Rule::own()),
            'organisations' => Rule::own('id'),
            // Our own sales leads: no organisation's, so nobody held reads one.
            'pilot_enquiries' => Rule::sql('false'),
            'wallboard_dashboard_entries' => Rule::through('dashboard_id', 'wallboard_dashboards'),
            'wallboard_dashboards' => Rule::sql(self::WALLBOARD_CLIENT),
            // A screen opens a pairing before anybody claims it for an organisation.
            'wallboard_pairings' => Rule::sql('client_id is null or ' . self::WALLBOARD_CLIENT),
            'wallboard_panes' => Rule::sql(self::WALLBOARD_CLIENT),
            'wallboard_rules' => Rule::through('dashboard_id', 'wallboard_dashboards'),
        ];
    }

    public function leftOut(): array
    {
        return [
            'auth_events' => 'a person\'s own sign-ins, written before anybody is known',
            'billing_webhook_events' => 'ids of webhooks already handled, no organisation',
            'cache' => 'framework cache',
            'cache_locks' => 'framework cache',
            'failed_jobs' => 'queue bookkeeping, written by the worker',
            'fleet_sso_unlinked_accounts' => 'read to sign a person in, before anybody is known',
            'job_batches' => 'queue bookkeeping, written by the worker',
            'jobs' => 'the queue, written and read by the worker',
            'migrations' => 'framework bookkeeping',
            'outbound_testers' => 'who a non-production copy may send to, the same for every organisation',
            'password_reset_tokens' => 'read before anybody is signed in',
            'personal_access_tokens' => 'read to sign a machine in, before anybody is known',
            'sessions' => 'read to sign a person in, before anybody is known',
            'step_counts' => 'totals for each step and day, nobody and no organisation in them',
            'terms_acceptances' => 'a person\'s own acceptance, whichever organisations they are in',
            'trusted_devices' => 'read to sign a person in, before anybody is known',
            'users' => 'read to sign a person in; one person may be in several organisations, or in none yet',
        ];
    }
}
