<?php

declare(strict_types=1);

namespace Tests\Support\Attacker;

use App\Contracts\Adapters\StorageAdapterInterface;
use App\Enums\OrganisationRole;
use App\Factories\UserWriteFactory;
use App\Models\AiReviewFlag;
use App\Models\AreaRoom;
use App\Models\CaptureIssue;
use App\Models\CaptureLink;
use App\Models\CaptureRecordItem;
use App\Models\CaptureSelfie;
use App\Models\CaptureSignOff;
use App\Models\EvidenceLink;
use App\Models\EvidenceRecord;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionReport;
use App\Models\InspectionSection;
use App\Models\InspectionTemplate;
use App\Models\Lease;
use App\Models\Organisation;
use App\Models\OrganisationInvitation;
use App\Models\Property;
use App\Models\PropertyAssignment;
use App\Models\PropertyInventoryItem;
use App\Models\ReportLink;
use App\Models\SharedConditionPhoto;
use App\Models\SigningToken;
use App\Models\Site;
use App\Models\User;
use App\Support\Tenancy\CurrentOrganisation;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Zekini\BreakInCheck\Victim;
use Zekini\BreakInCheck\VictimRows;
use Zekini\Wallboard\Models\Dashboard;
use Zekini\Wallboard\Models\DashboardEntry;
use Zekini\Wallboard\Models\Pane;

/**
 * PTR-88: the organisation under attack, with one record of every kind a route takes an id for and marked text in
 * everything a person writes.
 */
final class PropertyTrailVictim implements Victim
{
    public const string MARKER = 'zzvictimzz';

    private const string CAPTURE_TOKEN = 'victim-capture-token';
    private const string DEVICE_SECRET = 'victim-device-secret-victim-device-secre';
    private const string SHARE_TOKEN = 'victim-share-token';
    private const string INVITATION_TOKEN = 'victiminvitationtoken';
    private const string REPORT_TOKEN = 'victim-report-token';
    private const string SIGNING_TOKEN = 'victim-signing-token';
    private const string PAIRING_CODE = 'VICTIM';
    private const string PHASE = 'incoming';
    private const string SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public readonly Organisation $organisation;

    public readonly User $owner;

    /** Whoever holds the links the victim gave out: a tenant, a screen on a wall. They have no account of their own. */
    public readonly User $linkHolder;

    public readonly Property $property;

    private readonly VictimRows $rows;

    /** @var array<string, Model> each record to the name routes and forms call its id by */
    private array $records = [];

    private readonly int $deviceId;

    /** @var list<int> */
    private array $insiders = [];

    public function __construct()
    {
        $this->rows = new VictimRows();
        $this->organisation = self::organisation(self::MARKER . ' Ltd');
        $this->owner = self::person($this->organisation, OrganisationRole::Admin, self::MARKER);
        $this->linkHolder = User::factory()->create(['name' => 'Link holder']);

        $tenant = app(CurrentOrganisation::class);
        $tenant->set($this->organisation->id);

        $this->property = $this->buildProperty();
        self::assign($this->owner, $this->property, OrganisationRole::PropertyManager);
        $this->buildCapture();
        $this->buildInspections();
        $this->buildWallboard();
        $this->buildAccess();

        $tenant->clear();
    }

    /** On the largest plan, so that a full plan is never what refuses somebody. */
    public static function organisation(string $name): Organisation
    {
        return self::make(Organisation::class, [
            'currency' => 'ZAR',
            'name' => $name,
            'settings' => ['plan' => 'portfolio'],
            // Not made from the name: a colleague may read it, and marked text in it would read as a leak.
            'slug' => 'organisation-' . Str::lower(Str::random(6)),
            'status' => 'active',
            'timezone' => 'Africa/Johannesburg',
            'uuid' => (string) Str::uuid(),
        ]);
    }

    public static function person(Organisation $organisation, OrganisationRole $role, string $name): User
    {
        $user = User::factory()->create([
            'email' => Str::lower(Str::slug($name)) . '.' . Str::lower(Str::random(6)) . '@example.test',
            'name' => $name,
        ]);
        $users = app(UserWriteFactory::class);
        $users->attachToOrganisation($user, $organisation, $role->value);
        $users->acceptTerms($user);

        return $user;
    }

    public static function assign(User $user, Property $property, OrganisationRole $role): void
    {
        self::make(PropertyAssignment::class, [
            'organisation_id' => $property->organisation_id,
            'property_id' => $property->id,
            'role' => $role->value,
            'user_id' => $user->id,
        ]);
    }

    /** Another tenancy, on a property of its own, with a live photo link that opens with the token given. */
    public static function tenancy(Organisation $organisation, string $token): Lease
    {
        $property = self::make(Property::class, ['name' => 'Next door', 'organisation_id' => $organisation->id]);
        $room = self::make(AreaRoom::class, [
            'name' => 'Lounge',
            'organisation_id' => $organisation->id,
            'property_id' => $property->id,
            'room_type' => 'lounge',
        ]);
        $lease = self::make(Lease::class, [
            'lease_reference' => 'NEXT-DOOR',
            'organisation_id' => $organisation->id,
            'property_id' => $property->id,
            'start_date' => now()->subMonth()->toDateString(),
            'status' => 'active',
            'tenant_name' => 'Next door tenant',
        ]);
        self::cover($lease, $room);
        self::link($lease, $token);

        return $lease;
    }

    /** @return array<string, string> what a link holder sends: the token of each link, never known to a wrong person */
    public static function linkHeaders(): array
    {
        return [
            'X-Capture-Token' => self::CAPTURE_TOKEN,
            'X-Device-Secret' => self::DEVICE_SECRET,
            'X-Share-Token' => self::SHARE_TOKEN,
        ];
    }

    /**
     * Takes the records as they are now. Call it after every person and token is made.
     *
     * @param  list<User>  $insiders  the victim's own people, who may know its name
     */
    public function remember(array $insiders): void
    {
        $this->insiders = array_map(static fn(User $user): int => $user->id, [
            $this->owner,
            $this->linkHolder,
            ...$insiders,
        ]);
        $records = [$this->owner, ...array_values($this->records)];
        $columns = ['adjoins_area_room_id' => $this->id('room'), 'capture_link_id' => $this->id('capture_link')];

        // What one of the organisation's own people writes for themselves carries its id too.
        $insiders !== []
            ? $this->rows->remember($records, [$this->organisation], $columns)
            : $this->rows->remember(
                [$this->organisation, ...$records],
                [],
                [
                    ...$columns,
                    'client_id' => (string) $this->organisation->id,
                ],
            );
    }

    public function marker(): string
    {
        return self::MARKER;
    }

    public function name(): string
    {
        return self::MARKER . ' Ltd';
    }

    public function isInsider(?Authenticatable $person): bool
    {
        return $person instanceof User && in_array($person->id, $this->insiders, true);
    }

    public function names(Route $route): bool
    {
        return $route->parameterNames() !== [];
    }

    public function pathFor(Route $route): ?string
    {
        $path = '/' . $route->uri();

        foreach ($route->parameterNames() as $name) {
            $id = $this->parameter($route->uri(), $name);

            if ($id === null) {
                return null;
            }

            $path = str_replace(['{' . $name . '}', '{' . $name . '?}'], rawurlencode((string) $id), $path);
        }

        return $path;
    }

    public function asQuery(): array
    {
        return [
            'inspection_id' => $this->id('inspection'),
            'lease_id' => $this->id('lease'),
            'organisation_id' => $this->organisation->id,
            'property_id' => $this->id('property'),
            'user_id' => $this->owner->id,
        ];
    }

    public function idFor(string $name, bool $public = false): int|string|null
    {
        $name = Str::snake($name);

        return match ($name) {
            'organisation', 'organisation_id' => $this->organisation->id,
            'user', 'user_id' => $this->owner->id,
            'device' => $this->deviceId,
            'code' => self::PAIRING_CODE,
            // Forms name a property first: `attachable_type` is filled in with its first choice.
            'attachable_id' => $this->id('property'),
            'area', 'area_id', 'area_room_id', 'room_id', 'adjoins_area_room_id' => $this->id('room'),
            'photo', 'photo_id', 'evidence_link_id', 'replaces_link_id' => $this->id('photo'),
            'into_room_id' => $this->id('second_room'),
            // What a form takes that a guess would not be.
            'phase' => self::PHASE,
            'phone' => '+27820000000',
            'signature' => self::SIGNATURE,
            'channel_name' => 'private-organisation.' . $this->organisation->id,
            default => ($this->records[Str::beforeLast($name, '_id')] ?? null)?->getKey(),
        };
    }

    public function changed(): bool
    {
        return $this->rows->changed();
    }

    private function id(string $record): int
    {
        return (int) $this->records[$record]->getKey();
    }

    private function parameter(string $uri, string $name): int|string|null
    {
        return match (true) {
            $name === 'token' => match (true) {
                str_contains($uri, 'invitations/') => self::INVITATION_TOKEN,
                str_contains($uri, 'sign/') => self::SIGNING_TOKEN,
                str_starts_with($uri, 'r/') => self::REPORT_TOKEN,
                default => null,
            },
            // Only a submitted inspection has a report, signatures and links to send.
            $name === 'inspection' && Str::contains($uri, ['/report', '/sign', '/deliveries', '/contacts'])
                => $this->id('submitted_inspection'),
            $name === 'area' => $this->id('site_area'),
            // The first problem in the signed room, as the sign-off itself numbers them.
            $name === 'issue' => $this->id('room') . ':0',
            default => $this->idFor($name),
        };
    }

    private function buildProperty(): Property
    {
        $site = $this->add('site', Site::class, ['name' => self::MARKER, 'site_type' => 'multi_unit']);
        $property = $this->add('property', Property::class, [
            'address_line_1' => self::MARKER,
            'name' => self::MARKER,
            'notes' => self::MARKER,
            'site_id' => $site->id,
        ]);
        $this->add('site_area', AreaRoom::class, [
            'name' => self::MARKER,
            'room_type' => 'garden',
            'site_id' => $site->id,
        ]);
        $room = $this->add('room', AreaRoom::class, [
            'name' => self::MARKER,
            'notes' => self::MARKER,
            'property_id' => $property->id,
            'room_type' => 'lounge',
        ]);
        $this->add('second_room', AreaRoom::class, [
            'name' => self::MARKER . ' 2',
            'property_id' => $property->id,
            'room_type' => 'lounge',
        ]);
        $this->add('item', PropertyInventoryItem::class, [
            'area_room_id' => $room->id,
            'expected_quantity' => 1,
            'label' => self::MARKER,
            'property_id' => $property->id,
        ]);
        $earlier = $this->add('earlier_lease', Lease::class, [
            'lease_reference' => self::MARKER . '-1',
            'property_id' => $property->id,
            'start_date' => now()->subYears(2)->toDateString(),
            'status' => Lease::STATUS_ENDED,
            'tenant_name' => self::MARKER,
        ]);
        $lease = $this->add('lease', Lease::class, [
            'lease_reference' => self::MARKER . '-2',
            'previous_lease_id' => $earlier->id,
            'property_id' => $property->id,
            'start_date' => now()->subMonth()->toDateString(),
            'status' => 'active',
            'tenant_name' => self::MARKER,
        ]);
        self::cover($lease, $room);

        return $property;
    }

    private function buildCapture(): void
    {
        $lease = $this->id('lease');
        $room = $this->id('room');
        $phase = ['lease_id' => $lease, 'phase' => self::PHASE];
        $link = self::link($this->records['lease'], self::CAPTURE_TOKEN);
        $link->forceFill(['sent_email' => self::MARKER . '@tenant.test', 'sent_phone' => '+27000000000'])->save();
        $this->records['capture_link'] = $link;
        $captured = [...$phase, 'capture_link_id' => $link->id];
        $recorded = [...$captured, 'recorded_at' => now(), 'recorded_by' => self::MARKER];
        $file = self::file('evidence');

        $evidence = $this->add('evidence', EvidenceRecord::class, [
            'file_name' => self::MARKER . '.jpg',
            'file_size_bytes' => strlen(self::MARKER),
            'mime_type' => 'image/jpeg',
            'sha256_hash' => $file['sha256'],
            'storage_path' => $file['path'],
            'uploaded_by_user_id' => $this->owner->id,
        ]);
        $photo = $this->add('photo', EvidenceLink::class, [
            'area_room_id' => $room,
            'attachable_id' => $lease,
            'attachable_type' => new Lease()->getMorphClass(),
            'capture_link_id' => $link->id,
            'evidence_record_id' => $evidence->id,
            'label' => self::MARKER,
            'phase' => self::PHASE,
        ]);
        $this->add('capture_issue', CaptureIssue::class, [
            ...$recorded,
            'area_room_id' => $room,
            'issue_key' => 'victim-issue',
            'kind' => 'broken',
            'note' => self::MARKER,
        ]);
        $this->add('capture_record_item', CaptureRecordItem::class, [
            ...$recorded,
            'item_key' => 'victim-meter',
            'kind' => 'meter',
            'label' => self::MARKER,
            'reading' => '1',
        ]);
        $this->add('flag', AiReviewFlag::class, [
            ...$phase,
            'area_room_id' => $room,
            'concern' => self::MARKER,
            'confidence' => 50,
            'model' => 'victim',
            'provider' => 'victim',
            'source_evidence_link_ids' => [$photo->id],
            'status' => AiReviewFlag::STATUS_PENDING,
        ]);
        $selfie = self::file('selfie');
        $this->add('selfie', CaptureSelfie::class, [
            ...$captured,
            'file_size_bytes' => strlen(self::MARKER),
            'mime_type' => 'image/jpeg',
            'sha256_hash' => $selfie['sha256'],
            'storage_path' => $selfie['path'],
            'taken_at' => now(),
        ]);
        $this->add('sign_off', CaptureSignOff::class, [
            ...$captured,
            'comment' => self::MARKER,
            'content' => [
                'lease_id' => $lease,
                'phase' => self::PHASE,
                'property_name' => self::MARKER,
                'rooms' => [[
                    'condition' => 'good',
                    'id' => $room,
                    'issues' => [['kind' => 'broken', 'note' => self::MARKER, 'photos' => []]],
                    'name' => self::MARKER,
                    'photos' => [$file['sha256']],
                ]],
                'tenant_name' => self::MARKER,
            ],
            'content_hash' => hash('sha256', self::MARKER),
            'declaration_version' => '1',
            'declarations' => [['key' => 'true', 'text' => self::MARKER]],
            'phone_unlocked' => false,
            'signature_image' => self::MARKER,
            'signed_at' => now(),
            'signer_name' => self::MARKER,
            'version' => 1,
        ]);
        $shared = self::file('shared');
        $this->add('shared', SharedConditionPhoto::class, [
            'approved_at' => now(),
            'approved_by_user_id' => $this->owner->id,
            'area_room_id' => $room,
            'description' => self::MARKER,
            'lease_id' => $lease,
            'mime_type' => 'image/jpeg',
            'sha256_hash' => $shared['sha256'],
            'source_lease_id' => $this->id('earlier_lease'),
            'storage_path' => $shared['path'],
        ]);
    }

    private function buildInspections(): void
    {
        $about = [
            'lease_id' => $this->id('lease'),
            'overall_notes' => self::MARKER,
            'performed_by_user_id' => $this->owner->id,
            'property_id' => $this->id('property'),
        ];
        $draft = $this->add('inspection', Inspection::class, [
            ...$about,
            'phase' => 'outgoing',
            'status' => Inspection::STATUS_DRAFT,
        ]);
        $submitted = $this->add('submitted_inspection', Inspection::class, [
            ...$about,
            'phase' => self::PHASE,
            'status' => Inspection::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        foreach (['section' => $draft, 'submitted_section' => $submitted] as $name => $inspection) {
            $section = $this->add($name, InspectionSection::class, [
                'area_room_id' => $this->id('room'),
                'inspection_id' => $inspection->id,
                'room_type' => 'lounge',
                'title' => self::MARKER,
            ]);
            $this->add("{$name}_item", InspectionItem::class, [
                'condition' => 'good',
                'inspection_section_id' => $section->id,
                'label' => self::MARKER,
                'note' => self::MARKER,
            ]);
        }

        $this->add('template', InspectionTemplate::class, [
            'is_active' => true,
            'name' => self::MARKER,
            'room_type' => 'lounge',
        ]);
        $file = self::file('report');
        $report = $this->add('report', InspectionReport::class, [
            'inspection_id' => $submitted->id,
            'locked_at' => now(),
            'reference' => self::MARKER,
            'sha256' => $file['sha256'],
            'size_bytes' => strlen(self::MARKER),
            'storage_path' => $file['path'],
            'version' => 1,
        ]);
        $this->add('report_link', ReportLink::class, [
            'expires_at' => now()->addWeek(),
            'inspection_report_id' => $report->id,
            'token_hash' => ReportLink::hash(self::REPORT_TOKEN),
        ]);
        $this->add('signing_token', SigningToken::class, [
            'expires_at' => now()->addWeek(),
            'inspection_id' => $submitted->id,
            'party' => 'tenant',
            'token_hash' => SigningToken::hash(self::SIGNING_TOKEN),
        ]);
    }

    private function buildWallboard(): void
    {
        $held = [
            'client_id' => (string) $this->organisation->id,
            'name' => self::MARKER,
            'owner_id' => (string) $this->owner->id,
        ];
        $pane = $this->records['pane'] = self::make(Pane::class, [...$held, 'settings' => []]);
        $dashboard =
            $this->records['dashboard'] = self::make(Dashboard::class, [
                ...$held,
                'display' => [],
                'share_expires_at' => now()->addWeek(),
                'share_token' => self::SHARE_TOKEN,
                'visibility' => 'client',
            ]);
        self::make(DashboardEntry::class, [
            'dashboard_id' => $dashboard->getKey(),
            'layout' => [],
            'overrides' => [],
            'pane_id' => $pane->getKey(),
            'position' => 0,
        ]);
        DB::table('wallboard_pairings')->insert([
            'client_id' => (string) $this->organisation->id,
            'code' => self::PAIRING_CODE,
            'created_at' => now(),
            'device_hash' => hash('sha256', self::DEVICE_SECRET),
            'expires_at' => now()->addWeek(),
            'id' => (string) Str::ulid(),
            'updated_at' => now(),
        ]);
    }

    private function buildAccess(): void
    {
        $this->records['invitation'] = self::make(OrganisationInvitation::class, [
            'email' => self::MARKER . '@invited.test',
            'expires_at' => now()->addWeek(),
            'invited_by' => $this->owner->id,
            'organisation_id' => $this->organisation->id,
            'role' => OrganisationRole::Viewer->value,
            'token_hash' => hash('sha256', self::INVITATION_TOKEN),
        ]);
        $this->deviceId = (int) DB::table('trusted_devices')->insertGetId([
            'created_at' => now(),
            'expires_at' => now()->addWeek(),
            'label' => self::MARKER,
            'token_hash' => hash('sha256', self::MARKER),
            'updated_at' => now(),
            'user_id' => $this->owner->id,
        ]);
    }

    private static function cover(Lease $lease, AreaRoom $room): void
    {
        DB::table('lease_areas')->insert([
            'area_room_id' => $room->id,
            'created_at' => now(),
            'lease_id' => $lease->id,
            'organisation_id' => $lease->organisation_id,
            'updated_at' => now(),
        ]);
    }

    private static function link(Lease $lease, string $token): CaptureLink
    {
        return self::make(CaptureLink::class, [
            'expires_at' => now()->addWeek(),
            // Opened before, so that a first visit's history entry is not what reads as a change.
            'last_used_at' => now(),
            'lease_id' => $lease->id,
            'organisation_id' => $lease->organisation_id,
            'phase' => self::PHASE,
            'token_encrypted' => $token,
            'token_hash' => CaptureLink::hash($token),
        ]);
    }

    /** @return array{path: string, sha256: string} a stored file whose bytes are the marked text */
    private static function file(string $name): array
    {
        $path = 'victim/' . $name;
        app(StorageAdapterInterface::class)->put($path, self::MARKER);

        return ['path' => $path, 'sha256' => hash('sha256', self::MARKER . $name)];
    }

    /**
     * One of the organisation's own records, kept under the name its id goes by.
     *
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @param  array<string, mixed>  $values
     * @return T
     */
    private function add(string $name, string $model, array $values): Model
    {
        return $this->records[$name] = self::make($model, [
            'organisation_id' => $this->organisation->id,
            ...$values,
        ]);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @param  array<string, mixed>  $values
     * @return T
     */
    private static function make(string $model, array $values): Model
    {
        $record = new $model();
        $record->forceFill($values)->save();

        return $record;
    }
}
