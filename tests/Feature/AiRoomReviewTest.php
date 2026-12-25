<?php

declare(strict_types=1);

use App\Contracts\Adapters\AiInputCheckInterface;
use App\Contracts\Adapters\AiVisionAdapterInterface;
use App\Contracts\Adapters\StorageAdapterInterface;
use App\Contracts\Adapters\WhatsAppAdapterInterface;
use App\Models\AiReviewFlag;
use App\Models\CaptureSignOff;
use App\Models\EvidenceLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeStorageAdapter;

use function Pest\Laravel\actingAs;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    config(['ai.review.enabled' => true]);
    resetTenant();
    ['organisation' => $this->organisation, 'user' => $this->user] = tenantUser('airev');
    app()->instance(StorageAdapterInterface::class, new FakeStorageAdapter());

    $this->vision = new class implements AiVisionAdapterInterface {
        /** @var list<array{room: string, photos: list<array{mime: string, bytes: string}>}> */
        public array $calls = [];

        public bool $fails = false;

        public function configured(): bool
        {
            return true;
        }

        public function model(): string
        {
            return 'fake-model';
        }

        public function review(string $roomName, array $photos): array
        {
            if ($this->fails) {
                throw new RuntimeException('down');
            }

            $this->calls[] = ['room' => $roomName, 'photos' => $photos];

            return [['concern' => 'Possible damp patch on the ceiling', 'confidence' => 62]];
        }
    };
    app()->instance(AiVisionAdapterInterface::class, $this->vision);

    $this->inputCheck = new class implements AiInputCheckInterface {
        /** @var array<string, string> reference => why it is held */
        public array $held = [];

        /** @var array<string, string> reference => the bytes or text checked */
        public array $seen = [];

        public bool $configured = true;

        public bool $fails = false;

        public function configured(): bool
        {
            return $this->configured;
        }

        public function photo(string $reference, string $jpeg): ?string
        {
            return $this->answer($reference, $jpeg);
        }

        public function text(string $reference, string $text): ?string
        {
            return $this->answer($reference, $text);
        }

        private function answer(string $reference, string $input): ?string
        {
            if ($this->fails) {
                throw new RuntimeException('down');
            }

            $this->seen[$reference] = $input;

            return $this->held[$reference] ?? null;
        }
    };
    app()->instance(AiInputCheckInterface::class, $this->inputCheck);

    $this->whatsApp = new class implements WhatsAppAdapterInterface {
        /** @var list<array{recipient: string, message: string}> */
        public array $sent = [];

        public function sendMessage(string $idempotencyKey, string $recipient, string $message): array
        {
            $this->sent[] = ['recipient' => $recipient, 'message' => $message];

            return [];
        }
    };
    app()->instance(WhatsAppAdapterInterface::class, $this->whatsApp);

    $this->staff = function () {
        $this->flushHeaders();

        return actingAs($this->user)->withHeader('X-Organisation-Id', (string) $this->organisation->id);
    };

    $property = ($this->staff)()
        ->postJson('/api/v1/properties', propertyPayload('Review House'))
        ->assertCreated()
        ->json('data');
    $this->lease = ($this->staff)()
        ->postJson('/api/v1/properties/' . $property['id'] . '/leases', [
            'lease_reference' => 'LEASE-30',
            'tenant_name' => 'R. Tenant',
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

    $this->tenant = function (string $method, string $path, array $fields = []) {
        auth()->guard('web')->logout();
        auth()->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
        resetTenant();

        return $this->withHeaders(['X-Capture-Token' => $this->token, 'Accept' => 'application/json'])->{$method}(
            '/api/v1/capture/' . $path,
            $fields,
        );
    };

    $this->hall = ['room_key' => 'hall', 'room_name' => 'Hall'];
    $this->roomId = ($this->tenant)('post', 'photos', [
        ...$this->hall,
        'file' => UploadedFile::fake()->image('hall.jpg', 20, 20),
    ])->assertCreated()->json('data.area_room_id');

    $this->signOff = fn() => CaptureSignOff::query()->create([
        'organisation_id' => $this->organisation->id,
        'lease_id' => $this->lease['id'],
        'phase' => 'incoming',
        'version' => 1,
        'signer_name' => 'R. Tenant',
        'signature_image' => 'data:image/png;base64,AAAA',
        'declaration_version' => 'v1',
        'declarations' => [],
        'content_hash' => str_repeat('a', 64),
        'content' => [],
        'phone_unlocked' => true,
        'signed_at' => now(),
    ]);
    $this->review = fn() => ($this->staff)()->postJson('/api/v1/leases/' . $this->lease['id'] . '/ai-review', [
        'phase' => 'incoming',
    ]);
});

it('starts only once the property is captured, and not at all when switched off', function (): void {
    ($this->review)()
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The AI review starts once the tenant has captured and signed off this phase.');

    ($this->signOff)();
    config(['ai.review.enabled' => false]);
    ($this->review)()->assertUnprocessable()->assertJsonPath('message', 'The AI review is switched off.');

    expect($this->vision->calls)->toBe([])->and(AiReviewFlag::query()->count())->toBe(0);
});

it('flags a room with its confidence, sending the provider only the room name and re-encoded photos', function (): void {
    ($this->signOff)();

    ($this->review)()
        ->assertCreated()
        ->assertJsonPath('data.0.concern', 'Possible damp patch on the ceiling')
        ->assertJsonPath('data.0.confidence', 62)
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.suggested_by_ai', true);

    expect($this->vision->calls)
        ->toHaveCount(1)
        ->and($this->vision->calls[0]['room'])
        ->toBe('Hall')
        ->and($this->vision->calls[0]['photos'][0]['mime'])
        ->toBe('image/jpeg')
        ->and(str_contains((string) json_encode($this->vision->calls), 'R. Tenant'))
        ->toBeFalse()
        ->and(str_contains((string) json_encode($this->vision->calls), 'Review House'))
        ->toBeFalse();
});

it('fails closed when the provider is down, leaving earlier flags as they were', function (): void {
    ($this->signOff)();
    ($this->review)()->assertCreated();

    $this->vision->fails = true;
    ($this->review)()
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The AI review is unavailable right now. Nothing was changed.');

    expect(AiReviewFlag::query()->count())->toBe(1);
});

it('refuses a review when an area has no name', function (): void {
    ($this->signOff)();
    // The API does not save a blank name, so one can only come from older data; simulate it.
    App\Models\AreaRoom::query()->whereKey($this->roomId)->update(['name' => ' ']);

    ($this->review)()->assertUnprocessable()->assertJsonPath('message', 'Name every area before the AI review.');
});

it('tells the tenant nothing until a person approves, then asks on the same link and links before to after', function (): void {
    config(['services.push.enabled' => false]);
    ($this->signOff)();
    $flag = ($this->review)()->assertCreated()->json('data.0');

    ($this->tenant)('get', '')->assertOk()->assertJsonPath('data.follow_ups', []);
    ($this->tenant)('post', 'notifications/fallback', ['phone' => '+27821234567'])->assertOk();
    expect($this->whatsApp->sent)->toBe([]);

    ($this->staff)()
        ->postJson('/api/v1/leases/' . $this->lease['id'] . '/ai-review/' . $flag['id'] . '/approve', [
            'kind' => 'closer',
            'note' => 'The corner by the window',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.link_live', true)
        ->assertJsonPath('data.notified_by', 'whatsapp');

    expect($this->whatsApp->sent)->toHaveCount(1)->and($this->whatsApp->sent[0]['recipient'])->toBe('+27821234567');

    ($this->tenant)('get', '')
        ->assertOk()
        ->assertJsonPath('data.follow_ups.0.id', $flag['id'])
        ->assertJsonPath('data.follow_ups.0.kind', 'closer')
        ->assertJsonPath('data.follow_ups.0.note', 'The corner by the window')
        ->assertJsonMissingPath('data.follow_ups.0.concern');

    $after = ($this->tenant)('post', 'photos', [
        ...$this->hall,
        'ai_flag_id' => $flag['id'],
        'file' => UploadedFile::fake()->image('closer.jpg', 30, 30),
    ])->assertCreated()->json('data.id');

    $listed = ($this->staff)()
        ->getJson('/api/v1/leases/' . $this->lease['id'] . '/ai-review')
        ->assertOk()
        ->assertJsonPath('data.0.status', 'answered')
        ->json('data.0');

    expect($listed['after_evidence_link_ids'])
        ->toBe([$after])
        ->and($listed['before_evidence_link_ids'])
        ->toHaveCount(1);
});

it('refuses an answer for a flag nobody approved or for another room', function (): void {
    ($this->signOff)();
    $flag = ($this->review)()->assertCreated()->json('data.0');

    ($this->tenant)('post', 'photos', [
        ...$this->hall,
        'ai_flag_id' => $flag['id'],
        'file' => UploadedFile::fake()->image('x.jpg', 10, 10),
    ])->assertUnprocessable();
});

it('lets a person dismiss a flag once, and never approves a decided flag again', function (): void {
    ($this->signOff)();
    $flag = ($this->review)()->assertCreated()->json('data.0');
    $base = '/api/v1/leases/' . $this->lease['id'] . '/ai-review/' . $flag['id'];

    ($this->staff)()
        ->postJson($base . '/dismiss')
        ->assertOk()
        ->assertJsonPath('data.status', 'dismissed');
    ($this->staff)()->postJson($base . '/approve', ['kind' => 'closer'])->assertConflict();
    ($this->tenant)('get', '')->assertOk()->assertJsonPath('data.follow_ups', []);
});

it('rejects an unknown request kind', function (): void {
    ($this->signOff)();
    $flag = ($this->review)()->assertCreated()->json('data.0');

    ($this->staff)()->postJson('/api/v1/leases/' . $this->lease['id'] . '/ai-review/' . $flag['id'] . '/approve', [
        'kind' => 'liability',
    ])->assertUnprocessable();
});

it('counts AI calls per organisation against its plan, so one customer cannot use up another\'s', function (): void {
    config(['plans.plans.free.ai_review_monthly_calls' => 1]);
    ($this->signOff)();

    ($this->review)()->assertCreated();
    ($this->review)()
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Your plan has used its AI reviews for this month.');
    expect($this->vision->calls)->toHaveCount(1);

    // The same lease under another organisation stands in for a second customer's own review.
    $other = tenantUser('airev-other')['organisation'];
    $lease = App\Models\Lease::query()->allOrganisations()->findOrFail($this->lease['id']);
    app(App\Support\Tenancy\CurrentOrganisation::class)->set($this->organisation->id);
    $lease->organisation_id = $other->id;

    expect(app(App\Services\AiRoomReviewService::class)->run($lease, 'incoming'))->toHaveKey('flags');
    expect($this->vision->calls)->toHaveCount(2);
});

it('still stops every organisation at the app-wide limit', function (): void {
    config(['ai.review.monthly_call_cap' => 0]);
    ($this->signOff)();

    ($this->review)()->assertUnprocessable()->assertJsonPath('message', 'The AI review has reached its monthly limit.');
});

it('sends only photos the check calls clean, and marks a held one for a person until it is clean', function (): void {
    $second = ($this->tenant)('post', 'photos', [
        ...$this->hall,
        'file' => UploadedFile::fake()->image('note.jpg', 40, 40),
    ])->assertCreated()->json('data.id');
    $first = EvidenceLink::query()->allOrganisations()->where('id', '!=', $second)->sole()->id;
    ($this->signOff)();
    $this->inputCheck->held = ['evidence-link-' . $second => 'block'];

    ($this->review)()
        ->assertCreated()
        ->assertJsonPath('data.0.before_evidence_link_ids', [$first])
        ->assertJsonCount(1, 'meta.held_photos')
        ->assertJsonPath('meta.held_photos.0.evidence_link_id', $second)
        ->assertJsonPath('meta.held_photos.0.area_room_id', $this->roomId)
        ->assertJsonPath('meta.held_photos.0.reason', 'block');

    // The model gets the very bytes that were checked, and none of the held photo.
    expect(array_column($this->vision->calls[0]['photos'], 'bytes'))
        ->toBe([$this->inputCheck->seen['evidence-link-' . $first]])
        ->and($this->inputCheck->seen['area-room-' . $this->roomId])
        ->toBe('Hall');

    $url = '/api/v1/leases/' . $this->lease['id'] . '/ai-review';
    ($this->staff)()->getJson($url)->assertOk()->assertJsonPath('meta.held_photos.0.evidence_link_id', $second);

    $this->inputCheck->held = [];
    ($this->review)()->assertCreated()->assertJsonPath('meta.held_photos', []);
    expect($this->vision->calls[1]['photos'])->toHaveCount(2);
});

it('makes no AI call and uses no allowance for a room with nothing clean', function (): void {
    config(['plans.plans.free.ai_review_monthly_calls' => 1]);
    ($this->signOff)();
    $photo = 'evidence-link-' . EvidenceLink::query()->allOrganisations()->sole()->id;
    $this->inputCheck->held = [$photo => 'unsupported'];

    ($this->review)()->assertCreated()->assertJsonPath('data', [])->assertJsonCount(1, 'meta.held_photos');
    expect($this->vision->calls)->toBe([]);

    $this->inputCheck->held = [];
    ($this->review)()->assertCreated()->assertJsonCount(1, 'data');
});

it('sends nothing from a room whose name is held', function (): void {
    ($this->signOff)();
    $this->inputCheck->held = ['area-room-' . $this->roomId => 'block'];

    ($this->review)()->assertCreated()->assertJsonPath('meta.held_photos.0.reason', 'room_name');
    expect($this->vision->calls)->toBe([]);
});

it('changes nothing when the check cannot answer, and is off when it is not set up', function (): void {
    ($this->signOff)();
    ($this->review)()->assertCreated();

    $this->inputCheck->fails = true;
    ($this->review)()
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The AI review is unavailable right now. Nothing was changed.');

    $this->inputCheck->configured = false;
    ($this->review)()->assertUnprocessable()->assertJsonPath('message', 'The AI review is switched off.');

    expect($this->vision->calls)->toHaveCount(1)->and(AiReviewFlag::query()->count())->toBe(1);
});
