<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * PropertyTrail's view of the acceptance rows zekini/auth writes. Append-only (standards docs/legal-terms.md §5):
 * a correction is a new row, so this model refuses an update or a delete just as the package's own does.
 */
class TermsAcceptance extends Model
{
    #[\Override]
    protected static function booted(): void
    {
        static::updating(static fn(): never => throw new LogicException('Terms acceptances are never updated.'));
        static::deleting(static fn(): never => throw new LogicException('Terms acceptances are never deleted.'));
    }

    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return ['accepted_at' => 'immutable_datetime'];
    }
}
