/**
 * Fails a vitest test on any console.error (ZST-1467, PTR-73).
 *
 * Standard: standards docs/frontend-testing.md, "Console errors fail the test".
 * Allowlist: `consoleErrorAllowlist`, one entry per message with a reason and a card.
 *
 * The check runs after each test rather than throwing from console.error: throwing
 * mid-render unwinds React and reports whatever half-mounted tree was left.
 * A plain reassignment (not vi.spyOn), so a file's restoreAllMocks() cannot switch it off.
 */
import { afterEach, expect } from 'vitest';

export const consoleErrorAllowlist: { message: string; reason: string; card: string }[] = [];

function show(value: unknown): string {
  try {
    if (Object.prototype.toString.call(value) === '[object Error]') {
      const error = value as Error;
      return error.stack ?? error.message;
    }
    if (value !== null && typeof value === 'object') return JSON.stringify(value);
    return String(value);
  } catch {
    return '[unprintable]';
  }
}

let seen: string[] = [];
const reportError = console.error.bind(console);

console.error = (...args: unknown[]) => {
  const text = args.map(show).join(' ');

  if (!consoleErrorAllowlist.some((entry) => text.includes(entry.message))) {
    seen.push(text);
  }

  reportError(...args);
};

// Not cleared before each test: an error logged between tests (a late callback) is
// reported by the next afterEach instead of being wiped.
afterEach(() => {
  const errors = seen;
  seen = [];

  expect(errors, 'console.error was called during this test').toEqual([]);
});
