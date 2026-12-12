<?php

declare(strict_types=1);

namespace App\Support;

final class Legal
{
    /** The vendor of record, as the refund policy states it. */
    public const VENDOR_NAME = 'KZN2026 (PTY) Ltd';

    public const ABOUT_FILE = '.about';

    public const TERMS_VERSION = '1.0-2026-11-23';

    public const TERMS_FILE = '.terms';

    public const PRIVACY_FILE = '.privacy';

    public const REFUNDS_VERSION = '1.0-2026-12-05';

    public const REFUNDS_FILE = '.refunds';

    public const REPORT_DISCLAIMER =
        "This report is intended as a record of the property's condition at the time of inspection. "
            . 'Both parties should retain a copy.';
}
