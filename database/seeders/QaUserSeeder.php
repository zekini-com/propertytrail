<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Organisation;
use App\Models\User;
use App\Support\Legal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The fleet's one QA login (standards fleet-qa-walkthrough §5.1): the same on every product, and local only,
 * because a shared password is safe only where the account never leaves a laptop. Re-runnable.
 */
final class QaUserSeeder extends Seeder
{
    public const EMAIL = 'qa@zekini.co.za';

    // @mago-expect lint:no-literal-password
    public const PASSWORD = 'Qa-Local-Zekini-2026!';

    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The QA login is local only.');
        }

        $user = User::query()->firstOrNew(['email' => self::EMAIL]);
        $user->forceFill([
            'uuid' => $user->getAttribute('uuid') ?? (string) Str::uuid(),
            'name' => 'QA·User',
            'password' => self::PASSWORD,
            'email_verified_at' => $user->getAttribute('email_verified_at') ?? now(),
            'terms_accepted_at' => now(),
            'terms_version' => Legal::TERMS_VERSION,
        ])->save();

        $workspace = Organisation::query()->firstOrCreate(['slug' => 'qa-workspace-main'], [
            'name' => 'QA·Workspace Main',
            'uuid' => (string) Str::uuid(),
        ]);

        // The admin of its own workspace, which is what signing up gives: no platform privilege.
        $user->organisations()->syncWithoutDetaching([(int) $workspace->getKey() => ['role' => 'admin']]);
    }
}
