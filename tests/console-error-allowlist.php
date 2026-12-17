<?php

declare(strict_types=1);

/**
 * Console messages the browser tests tolerate (standards docs/frontend-testing.md).
 *
 * Empty is the goal. One entry per message, never a whole-suite switch-off. Each entry:
 *   message  a substring of the console.error text
 *   reason   why it cannot be fixed now
 *   card     the board card that removes the entry
 *
 * @return list<array{message: string, reason: string, card: string}>
 */
return [];
