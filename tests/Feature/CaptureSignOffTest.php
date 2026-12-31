<?php

declare(strict_types=1);

use App\Contracts\Adapters\MailAdapterInterface;
use App\Contracts\Adapters\StorageAdapterInterface;
use App\Contracts\Adapters\WhatsAppAdapterInterface;
use App\Models\AreaRoom;
use App\Models\AuditLog;
use App\Models\CaptureCountersignature;
use App\Models\CaptureIssueEvent;
use App\Models\CaptureSelfie;
use App\Models\CaptureSignOff;
use App\Support\CaptureDeclarations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\URL;
use Tests\Support\FakeStorageAdapter;

use function Pest\Laravel\actingAs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    resetTenant();
    ['organisation' => $this->organisation, 'user' => $this->user] = tenantUser('sign-off');
    app()->instance(StorageAdapterInterface::class, new FakeStorageAdapter());
    $this->mail = Mockery::spy(MailAdapterInterface::class);
    app()->instance(MailAdapterInterface::class, $this->mail);

    $this->staff = function () {
        $this->flushHeaders();

        return actingAs($this->user)->withHeader('X-Organisation-Id', (string) $this->organisation->id);
    };

    $property = ($this->staff)()
        ->postJson('/api/v1/properties', propertyPayload('Signed House'))
        ->assertCreated()
        ->json('data');

    $this->lease = ($this->staff)()
        ->postJson('/api/v1/properties/' . $property['id'] . '/leases', [
            'lease_reference' => 'LEASE-37',
            'tenant_name' => 'Thandi Tenant',
            'start_date' => '2026-01-01',
            'status' => 'active',
        ])
        ->assertCreated()
        ->json('data');

    $url = ($this->staff)()
        ->postJson('/api/v1/leases/' . $this->lease['id'] . '/capture-link', ['phase' => 'incoming'])
        ->assertCreated()
        ->json('data.url');
    $this->token = (string) parse_url((string) $url, PHP_URL_FRAGMENT);

    $this->tenant = function () {
        auth()->guard('web')->logout();
        auth()->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
        resetTenant();

        return $this->withHeaders(['X-Capture-Token' => $this->token, 'Accept' => 'application/json']);
    };

    $image = imagecreatetruecolor(120, 40);
    ob_start();
    imagepng($image);
    $this->signature = 'data:image/png;base64,' . base64_encode((string) ob_get_clean());

    $this->hall = ['room_key' => 'hall', 'room_name' => 'Hall'];
    ($this->tenant)()
        ->post('/api/v1/capture/photos', [
            ...$this->hall,
            'file' => UploadedFile::fake()->image('hall.jpg', 10, 10),
        ])
        ->assertCreated();
    ($this->tenant)()->post('/api/v1/capture/notes', [...$this->hall, 'condition' => 'good'])->assertCreated();

    $this->review = fn() => ($this->tenant)()->getJson('/api/v1/capture/sign-off')->assertOk()->json('data');

    $this->sign = fn(array $overrides = []) => ($this->tenant)()->post('/api/v1/capture/sign-off', [
        'signer_name' => 'Thandi Tenant',
        'signature' => $this->signature,
        'content_hash' => ($this->review)()['content_hash'],
        'declaration_version' => CaptureDeclarations::VERSION,
        'confirm_identity' => '1',
        'confirm_accuracy' => '1',
        'confirm_effect' => '1',
        'selfie' => UploadedFile::fake()->image('me.jpg', 12, 12),
        ...$overrides,
    ]);
});

it('shows the tenant a summary to review and records the signed, hashed version with its evidence', function (): void {
    $review = ($this->review)();

    expect($review['status'])
        ->toBe('unsigned')
        ->and($review['rooms'])
        ->toHaveCount(1)
        ->and($review['rooms'][0])
        ->toMatchArray(['name' => 'Hall', 'condition' => 'good', 'photo_count' => 1])
        ->and($review['declarations'][0]['text'])
        ->toContain('Thandi Tenant');

    ($this->sign)(['comment' => 'The geyser drips.'])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.content_hash', CaptureSignOff::query()->allOrganisations()->sole()->content_hash);

    $signOff = CaptureSignOff::query()->allOrganisations()->sole();

    expect($signOff->organisation_id)
        ->toBe($this->organisation->id)
        ->and($signOff->declarations)
        ->toBe($review['declarations'])
        ->and($signOff->comment)
        ->toBe('The geyser drips.')
        ->and($signOff->capture_selfie_id)
        ->toBe(CaptureSelfie::query()->allOrganisations()->sole()->id)
        ->and($signOff->phone_unlocked)
        ->toBeFalse()
        ->and(AuditLog::query()->where('event', 'capture_signed_off')->count())
        ->toBe(1)
        ->and(($this->review)()['status'])
        ->toBe('signed');

    ($this->sign)()->assertUnprocessable()->assertJsonPath('message', 'You have already signed this record.');
});

it('emails the tenant their signed copy as a PDF attachment', function (): void {
    ($this->tenant)()->postJson('/api/v1/capture/sign-off/email', ['email' => 'thandi@example.com'])->assertNotFound();

    ($this->sign)()->assertCreated();

    ($this->tenant)()->postJson('/api/v1/capture/sign-off/email', ['email' => 'nope'])->assertUnprocessable();
    ($this->tenant)()
        ->postJson('/api/v1/capture/sign-off/email')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'We have no email address for you. Type one to get your copy.');
    ($this->tenant)()
        ->postJson('/api/v1/capture/sign-off/email', ['email' => 'thandi@example.com'])
        ->assertOk()
        ->assertJsonPath('data.sent', true);

    $this->mail
        ->shouldHaveReceived('send')
        ->withArgs(
            fn(array $payload): bool => $payload['to'] === 'thandi@example.com'
            && $payload['attachments'][0]['content_type'] === 'application/pdf'
            && str_starts_with(base64_decode($payload['attachments'][0]['content']), '%PDF'),
        )
        ->once();
});

it('prefills the email staff entered and offers the copy on WhatsApp to the number the link went to', function (): void {
    Bus::fake();
    $this->organisation->forceFill(['settings' => ['delivery' => ['whatsapp' => true]]])->save();
    $whatsApp = Mockery::spy(WhatsAppAdapterInterface::class);
    app()->instance(WhatsAppAdapterInterface::class, $whatsApp);

    $url = ($this->staff)()
        ->postJson('/api/v1/leases/' . $this->lease['id'] . '/capture-link/send', [
            'phase' => 'incoming',
            'email' => 'thandi@example.com',
            'phone' => '+27764861545',
        ])
        ->assertCreated()
        ->json('data.url');
    $this->token = (string) parse_url((string) $url, PHP_URL_FRAGMENT);

    ($this->tenant)()->postJson('/api/v1/capture/sign-off/whatsapp')->assertNotFound();

    ($this->sign)()->assertCreated();

    $review = ($this->review)();
    expect($review['email_to'])->toBe('t•••@example.com')->and($review['whatsapp_to'])->toBe('•••• 1545');

    // The copy goes to the address on file without the tenant typing it.
    ($this->tenant)()
        ->postJson('/api/v1/capture/sign-off/email')
        ->assertOk()
        ->assertJsonPath('data.to', 't•••@example.com');
    $this->mail
        ->shouldHaveReceived('send')
        ->withArgs(fn(array $payload): bool => $payload['to'] === 'thandi@example.com')
        ->once();

    ($this->tenant)()->postJson('/api/v1/capture/sign-off/whatsapp')->assertOk()->assertJsonPath('data.sent', true);

    $whatsApp
        ->shouldHaveReceived('sendMessage')
        ->withArgs(
            fn(string $key, string $to, string $message): bool => $to === '+27764861545'
            && str_contains($message, '/capture/sign-off/shared/'),
        )
        ->once();

    $signed = CaptureSignOff::query()->allOrganisations()->sole();
    $shared = URL::temporarySignedRoute('capture.sign-off.shared-copy', now()->addDay(), ['signOff' => $signed->id]);

    $this->getJson($shared)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->getJson('/api/v1/capture/sign-off/shared/' . $signed->id)->assertForbidden();
});

it('does not offer WhatsApp when no number was sent or the organisation has it off', function (): void {
    ($this->sign)()->assertCreated();

    expect(($this->review)()['whatsapp_to'])->toBeNull();
    ($this->tenant)()->postJson('/api/v1/capture/sign-off/whatsapp')->assertUnprocessable();
});

it('emails staff the signed PDF and says what needs their attention', function (): void {
    ($this->sign)(['comment' => 'The geyser drips.'])->assertCreated();

    $this->mail
        ->shouldHaveReceived('send')
        ->withArgs(
            fn(array $payload): bool => (
                $payload['to'] === $this->user->email
                && str_starts_with($payload['subject'], 'Tenant disagreement or comment')
                && str_contains($payload['text'], 'The tenant added a comment.')
                && str_contains($payload['text'], 'not the landlord\'s agreement')
                && $payload['attachments'][0]['content_type'] === 'application/pdf'
            ),
        )
        ->once();

    $listed = ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs')
        ->assertOk()
        ->json('data');

    expect($listed[0]['attention'])->toBe(['The tenant added a comment.']);
});

it('keeps a failed staff email from undoing the signature', function (): void {
    $this->mail->shouldReceive('send')->andThrow(new RuntimeException('mail down'));

    ($this->sign)()->assertCreated();

    expect(CaptureSignOff::query()->allOrganisations()->count())->toBe(1);
});

it('leaves a room the tenant never captured out of the summary', function (): void {
    ($this->staff)()->postJson('/api/v1/properties/' . $this->lease['property_id'] . '/rooms', [
        'name' => 'Garage',
        'room_type' => 'other',
    ])->assertCreated();

    expect(collect(($this->review)()['rooms'])->pluck('name')->all())->toBe(['Hall']);
});

it('refuses a sign-off without both declarations or for content that changed after review', function (): void {
    ($this->sign)(['confirm_identity' => '0'])->assertUnprocessable()->assertJsonValidationErrors('confirm_identity');
    ($this->sign)(['confirm_accuracy' => null])->assertUnprocessable()->assertJsonValidationErrors('confirm_accuracy');
    ($this->sign)(['confirm_effect' => null])->assertUnprocessable()->assertJsonValidationErrors('confirm_effect');
    ($this->sign)(['content_hash' => str_repeat('0', 64)])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Something changed since you reviewed it. Review it again before you sign.');

    expect(CaptureSignOff::query()->allOrganisations()->count())->toBe(0);
});

it('marks the record changed after a later photo, and a new signature makes a second version', function (): void {
    ($this->sign)()->assertCreated();
    $first = CaptureSignOff::query()->allOrganisations()->sole();

    ($this->tenant)()
        ->post('/api/v1/capture/photos', [
            ...$this->hall,
            'file' => UploadedFile::fake()->image('more.jpg', 11, 11),
        ])
        ->assertCreated();

    expect(($this->review)()['status'])->toBe('changed');

    ($this->sign)()->assertCreated()->assertJsonPath('data.version', 2);

    expect($first->fresh()?->content_hash)
        ->toBe($first->content_hash)
        ->and(($this->review)()['status'])
        ->toBe('signed');

    $listed = ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs')
        ->assertOk()
        ->json('data');

    expect(array_column($listed, 'superseded'))->toBe([true, false]);
});

it('gives the tenant and staff a PDF copy, and keeps it from other organisations', function (): void {
    ($this->tenant)()->get('/api/v1/capture/sign-off/copy')->assertNotFound();
    ($this->sign)()->assertCreated();

    ($this->tenant)()
        ->get('/api/v1/capture/sign-off/copy')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $id = CaptureSignOff::query()->allOrganisations()->sole()->id;
    $copy = '/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs/' . $id . '/copy';

    ($this->staff)()->get($copy)->assertOk()->assertHeader('Content-Type', 'application/pdf');

    ['organisation' => $otherOrganisation, 'user' => $otherUser] = tenantUser('sign-off-other');

    actingAs($otherUser)
        ->withHeader('X-Organisation-Id', (string) $otherOrganisation->id)
        ->get($copy)
        ->assertNotFound();
});

it('lets staff answer each reported problem and countersign the same hashed record', function (): void {
    ($this->tenant)()
        ->post('/api/v1/capture/notes', [
            ...$this->hall,
            'issue_key' => 'tap',
            'issue_kind' => 'broken',
            'issue_note' => 'Tap will not close.',
        ])
        ->assertCreated();
    ($this->sign)()->assertCreated();

    $signOff = CaptureSignOff::query()->allOrganisations()->sole();
    $base = '/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs/' . $signOff->id;
    $issue = ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs')
        ->assertOk()
        ->json('data.0.issues.0');

    expect($issue['response'])->toBeNull();

    ($this->staff)()
        ->postJson($base . '/countersign', ['signer_name' => 'Pat Landlord', 'signature' => $this->signature])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Answer the 1 reported problem before you countersign.');

    ($this->staff)()
        ->putJson($base . '/issues/' . $issue['key'], ['response' => 'disputed'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Say why you dispute this problem.');

    ($this->staff)()
        ->putJson($base . '/issues/' . $issue['key'], ['response' => 'pre_existing', 'note' => 'Known since 2024.'])
        ->assertOk()
        ->assertJsonPath('data.issues.0.response', 'pre_existing');

    ($this->staff)()
        ->postJson($base . '/countersign', ['signer_name' => 'Pat Landlord', 'signature' => $this->signature])
        ->assertCreated()
        ->assertJsonPath('data.countersigned_by', 'Pat Landlord')
        ->assertJsonPath('data.countersign_hash', fn(mixed $hash): bool => is_string($hash) && strlen($hash) === 64);

    ($this->staff)()
        ->putJson($base . '/issues/' . $issue['key'], ['response' => 'acknowledged'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This record is already countersigned.');

    ($this->staff)()
        ->get($base . '/copy')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $countersignature = CaptureCountersignature::query()->allOrganisations()->sole();

    expect(AuditLog::query()->where('event', 'capture_countersigned')->count())
        ->toBe(1)
        ->and($signOff->fresh()->content_hash)
        ->toBe($signOff->content_hash)
        ->and($countersignature->content_hash)
        ->toBe($signOff->content_hash)
        ->and($countersignature->responses_hash)
        ->not
        ->toBe($signOff->content_hash)
        ->and(($this->review)()['status'])
        ->toBe('signed');
});

it('binds the tenant comment into the signed hash and shows a changed comment as a changed record', function (): void {
    $reviewed = ($this->review)()['content_hash'];

    ($this->sign)(['comment' => 'The geyser drips.'])->assertCreated();

    $signOff = CaptureSignOff::query()->allOrganisations()->sole();
    $expected = hash('sha256', json_encode(
        $signOff->content,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    ));

    expect($signOff->content['comment'])
        ->toBe('The geyser drips.')
        ->and($signOff->content_hash)
        ->toBe($expected)
        ->and($signOff->content_hash)
        ->not->toBe($reviewed);

    $signOff->forceFill(['comment' => 'Nothing to report.'])->save();

    expect(($this->review)()['status'])->toBe('changed');
});

it('refuses to countersign a superseded sign-off or answer a problem that is not in it', function (): void {
    ($this->sign)()->assertCreated();
    ($this->tenant)()
        ->post('/api/v1/capture/photos', [
            ...$this->hall,
            'file' => UploadedFile::fake()->image('hall2.jpg', 11, 11),
        ])
        ->assertCreated();
    ($this->sign)()->assertCreated();

    $first = CaptureSignOff::query()->allOrganisations()->where('version', 1)->sole();
    $base = '/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs/' . $first->id;

    ($this->staff)()
        ->postJson($base . '/countersign', ['signer_name' => 'Pat Landlord', 'signature' => $this->signature])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The tenant has signed a later version. Use that one.');

    ($this->staff)()
        ->putJson($base . '/issues/9:9', ['response' => 'acknowledged'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'That problem is not in this record.');
});

it('records meters, keys and inventory, and signs them into the hashed record', function (): void {
    $before = ($this->review)()['content_hash'];

    $meter = ['kind' => 'meter', 'item_key' => 'water', 'label' => 'water', 'reading' => '00412.7'];
    ($this->tenant)()->postJson('/api/v1/capture/records', $meter)->assertCreated();
    ($this->tenant)()
        ->postJson('/api/v1/capture/records', [
            'kind' => 'keys',
            'item_key' => 'key',
            'label' => 'key',
            'actual_quantity' => 3,
        ])
        ->assertCreated();
    ($this->tenant)()
        ->postJson('/api/v1/capture/records', [
            'kind' => 'inventory',
            'item_key' => 'sofa',
            'label' => 'Sofa',
            'expected_quantity' => 2,
            'actual_quantity' => 1,
            'condition' => 'good',
        ])
        ->assertCreated();
    // Saving the same reading again corrects it rather than adding a second one.
    ($this->tenant)()->postJson('/api/v1/capture/records', [...$meter, 'reading' => '00412.9'])->assertCreated();

    ($this->tenant)()->getJson('/api/v1/capture/records')->assertOk()->assertJsonCount(3, 'data');

    $review = ($this->review)();

    expect($review['content_hash'])->not->toBe($before)->and($review['records'])->toHaveCount(3);

    ($this->sign)()->assertCreated();

    $signOff = CaptureSignOff::query()->allOrganisations()->sole();

    expect($signOff->content['records'])
        ->toHaveCount(3)
        ->and($signOff->content['records'][2]['reading'])
        ->toBe('00412.9');

    ($this->staff)()
        ->get('/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs/' . $signOff->id . '/copy')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('refuses a meter without a reading, a bad meter type, and an inventory item without a condition', function (): void {
    ($this->tenant)()
        ->postJson('/api/v1/capture/records', ['kind' => 'meter', 'item_key' => 'water', 'label' => 'water'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reading');
    ($this->tenant)()
        ->postJson('/api/v1/capture/records', [
            'kind' => 'meter',
            'item_key' => 'gas',
            'label' => 'gas',
            'reading' => '1',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('label');
    ($this->tenant)()
        ->postJson('/api/v1/capture/records', [
            'kind' => 'inventory',
            'item_key' => 'sofa',
            'label' => 'Sofa',
            'expected_quantity' => 1,
            'actual_quantity' => 1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('condition');
});

it('compares the incoming and outgoing signed records room by room for staff', function (): void {
    ($this->sign)()->assertCreated();

    $url = ($this->staff)()
        ->postJson('/api/v1/leases/' . $this->lease['id'] . '/capture-link', ['phase' => 'outgoing'])
        ->assertCreated()
        ->json('data.url');
    $this->token = (string) parse_url((string) $url, PHP_URL_FRAGMENT);

    ($this->tenant)()
        ->post('/api/v1/capture/photos', [
            ...$this->hall,
            'file' => UploadedFile::fake()->image('hall-out.jpg', 14, 14),
        ])
        ->assertCreated();
    ($this->tenant)()->post('/api/v1/capture/notes', [...$this->hall, 'condition' => 'poor'])->assertCreated();
    ($this->tenant)()
        ->post('/api/v1/capture/notes', [
            ...$this->hall,
            'issue_key' => 'tap',
            'issue_kind' => 'broken',
            'issue_note' => 'Tap will not close.',
        ])
        ->assertCreated();
    ($this->sign)()->assertCreated();

    $comparison = ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/capture-comparison')
        ->assertOk()
        ->assertJsonPath('data.phases', ['incoming', 'outgoing'])
        ->assertJsonPath('data.rooms.0.name', 'Hall')
        ->assertJsonPath('data.rooms.0.changed', true)
        ->assertJsonPath('data.rooms.0.phases.incoming.condition', 'good')
        ->assertJsonPath('data.rooms.0.phases.incoming.problems', [])
        ->assertJsonPath('data.rooms.0.phases.outgoing.condition', 'poor')
        ->assertJsonPath('data.rooms.0.phases.outgoing.problems.0.kind', 'broken')
        ->json('data');

    expect($comparison['rooms'])->toHaveCount(1);
});

it('shows staff how complete a record is and tracks each acknowledged problem to verified', function (): void {
    ($this->tenant)()
        ->post('/api/v1/capture/notes', [
            ...$this->hall,
            'issue_key' => 'tap',
            'issue_kind' => 'broken',
            'issue_note' => 'Tap will not close.',
        ])
        ->assertCreated();
    ($this->sign)()->assertCreated();

    $signOff = CaptureSignOff::query()->allOrganisations()->sole();
    $base = '/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs/' . $signOff->id;
    $key = ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs')
        ->assertOk()
        ->assertJsonPath('data.0.completeness.rooms', 1)
        ->assertJsonPath('data.0.completeness.photos', 1)
        ->assertJsonPath('data.0.completeness.problems', 1)
        ->assertJsonPath('data.0.completeness.reviewed', false)
        ->assertJsonPath('data.0.completeness.tenant_signed', true)
        ->assertJsonPath('data.0.completeness.landlord_pending', true)
        ->assertJsonPath('data.0.issues.0.status', 'reported')
        ->json('data.0.issues.0.key');

    ($this->staff)()
        ->putJson($base . '/issues/' . $key . '/status', ['status' => 'assigned'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Acknowledge the problem before you track the work on it.');

    ($this->staff)()->putJson($base . '/issues/' . $key, ['response' => 'acknowledged'])->assertOk();
    ($this->staff)()
        ->postJson($base . '/countersign', ['signer_name' => 'Pat Landlord', 'signature' => $this->signature])
        ->assertCreated()
        ->assertJsonPath('data.completeness.landlord_pending', false)
        ->assertJsonPath('data.issues.0.status', 'acknowledged');

    ($this->staff)()
        ->putJson($base . '/issues/' . $key . '/status', ['status' => 'resolved'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The next step for this problem is assigned.');

    foreach (['assigned', 'resolved', 'verified'] as $step) {
        ($this->staff)()
            ->putJson($base . '/issues/' . $key . '/status', ['status' => $step])
            ->assertOk()
            ->assertJsonPath('data.issues.0.status', $step);
    }

    ($this->staff)()
        ->putJson($base . '/issues/' . $key . '/status', ['status' => 'verified'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'This problem is already verified.');

    expect(AuditLog::query()->where('event', 'capture_issue_progressed')->count())->toBe(3);
});

it('blocks countersigning until staff acknowledge the tenant comment, then sends the tenant the final record', function (): void {
    Bus::fake();
    $this->organisation->forceFill(['settings' => ['delivery' => ['whatsapp' => true]]])->save();
    $whatsApp = Mockery::spy(WhatsAppAdapterInterface::class);
    app()->instance(WhatsAppAdapterInterface::class, $whatsApp);

    $url = ($this->staff)()
        ->postJson('/api/v1/leases/' . $this->lease['id'] . '/capture-link/send', [
            'phase' => 'incoming',
            'email' => 'thandi@example.com',
            'phone' => '+27764861545',
        ])
        ->assertCreated()
        ->json('data.url');
    $this->token = (string) parse_url((string) $url, PHP_URL_FRAGMENT);

    ($this->sign)([
        'comment' => 'I do not agree the carpet was clean.',
        'position' => 'agrees_with_comments',
    ])->assertCreated();

    $signOff = CaptureSignOff::query()->allOrganisations()->sole();
    $base = '/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs/' . $signOff->id;
    $countersign = ['signer_name' => 'Pat Landlord', 'signature' => $this->signature];

    ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs')
        ->assertJsonPath('data.0.awaiting_acknowledgement', true)
        ->assertJsonPath('data.0.tenant_position', 'agrees_with_comments');

    ($this->staff)()
        ->postJson($base . '/countersign', $countersign)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The tenant added a comment. Acknowledge it before you countersign.');

    ($this->staff)()->postJson($base . '/acknowledge', ['note' => 'Seen.'])->assertOk();
    ($this->staff)()->postJson($base . '/acknowledge')->assertOk();

    ($this->staff)()->postJson($base . '/countersign', $countersign)->assertCreated();

    $this->mail
        ->shouldHaveReceived('send')
        ->withArgs(
            fn(array $payload): bool => (
                $payload['to'] === 'thandi@example.com'
                && str_contains($payload['subject'], 'Final countersigned inspection record')
                && str_ends_with($payload['attachments'][0]['filename'], '-final-countersigned.pdf')
            ),
        )
        ->once();
    $whatsApp
        ->shouldHaveReceived('sendMessage')
        ->withArgs(
            fn(string $key, string $to, string $message): bool => $to === '+27764861545'
            && str_contains($message, 'final countersigned'),
        )
        ->once();

    expect($signOff->fresh()->content_hash)->toBe($signOff->content_hash);
});

it('keeps both positions when the tenant disputes a finding and staff answer it', function (): void {
    ($this->tenant)()
        ->post('/api/v1/capture/notes', [
            ...$this->hall,
            'issue_key' => 'tap',
            'issue_kind' => 'broken',
            'issue_note' => 'Tap will not close.',
        ])
        ->assertCreated();

    ($this->sign)(['position' => 'disputes'])->assertUnprocessable();
    ($this->sign)(['position' => 'disputes', 'comment' => 'Tap was like that.'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Pick the finding or findings you dispute.');
    ($this->sign)([
        'position' => 'disputes',
        'comment' => 'Tap was like that.',
        'disputed_issues' => ['9:9'],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'One of the findings you named is not in this record.');

    $room = ($this->review)()['rooms'][0];
    expect($room['name'])->toBe('Hall');

    $key = (string) AreaRoom::query()->allOrganisations()->value('id') . ':0';

    ($this->sign)([
        'position' => 'disputes',
        'comment' => 'The tap was already broken when I moved in.',
        'disputed_issues' => [$key],
    ])->assertCreated();

    $signOff = CaptureSignOff::query()->allOrganisations()->sole();
    $base = '/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs/' . $signOff->id;

    expect($signOff->position())
        ->toBe('disputes')
        ->and($signOff->content['disputed_issues'])
        ->toBe([$key])
        ->and(($this->review)()['status'])
        ->toBe('signed');

    $this->mail
        ->shouldHaveReceived('send')
        ->withArgs(fn(array $payload): bool => str_starts_with($payload['subject'], 'Tenant disputes the record'))
        ->once();

    ($this->staff)()
        ->postJson($base . '/countersign', ['signer_name' => 'Pat Landlord', 'signature' => $this->signature])
        ->assertUnprocessable()
        ->assertJsonPath(
            'message',
            'The tenant disputes this record. Acknowledge their dispute before you countersign.',
        );

    ($this->staff)()->postJson($base . '/acknowledge')->assertOk();

    ($this->staff)()
        ->putJson($base . '/issues/' . $key, ['response' => 'info_requested'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Say what more information you need.');
    ($this->staff)()
        ->putJson($base . '/issues/' . $key, ['response' => 'info_requested', 'note' => 'When did it start?'])
        ->assertOk();
    ($this->staff)()
        ->postJson($base . '/countersign', ['signer_name' => 'Pat Landlord', 'signature' => $this->signature])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'You asked for more information on a problem. Answer it first.');

    ($this->staff)()
        ->putJson($base . '/issues/' . $key, ['response' => 'repair_planned', 'note' => 'Plumber Friday.'])
        ->assertOk();
    ($this->staff)()->putJson($base . '/issues/' . $key, ['response' => 'repair_completed'])->assertOk();
    ($this->staff)()
        ->postJson($base . '/countersign', ['signer_name' => 'Pat Landlord', 'signature' => $this->signature])
        ->assertCreated()
        ->assertJsonPath('data.tenant_position', 'disputes')
        ->assertJsonPath('data.issues.0.response', 'repair_completed');

    $history = ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/capture-sign-offs')
        ->assertOk()
        ->json('data.0.issues.0.history');

    expect(array_column($history, 'event'))
        ->toBe(['reported', 'tenant_disputed', 'info_requested', 'repair_planned', 'repair_completed'])
        ->and(array_column($history, 'actor'))
        ->toBe(['tenant', 'tenant', 'staff', 'staff', 'staff']);

    $shown = ($this->review)();
    expect($shown['signed']['position'])
        ->toBe('disputes')
        ->and($shown['staff_response']['issues'][0]['response'])
        ->toBe('repair_completed')
        ->and($shown['staff_response']['issues'][0]['history'])
        ->toHaveCount(5)
        ->and($shown['staff_response']['countersigned_at'])
        ->not->toBeNull();

    $entry = CaptureIssueEvent::query()->allOrganisations()->firstOrFail();
    expect(fn() => $entry->update(['note' => 'edited']))
        ->toThrow(LogicException::class)
        ->and(fn() => $entry->delete())
        ->toThrow(LogicException::class);
});

it('tells the tenant their copy was not sent when they are not a tester', function (): void {
    ($this->sign)()->assertCreated();
    $this->mail->shouldReceive('send')->andThrow(new Zekini\AppChrome\Outbound\OutboundBlocked(['t***@example.com']));

    ($this->tenant)()
        ->postJson('/api/v1/capture/sign-off/email', ['email' => 'thandi@example.com'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Not sent: recipient is not an allowlisted tester.');
});
