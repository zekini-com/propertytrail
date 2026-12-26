/*
 * Prod console-error reporter (ZST-1519). Standard: docs/frontend-testing.md,
 * "Prod console errors become cards".
 *
 * Reports uncaught errors, unhandled rejections and console.error to the app's own
 * POST /client-errors endpoint (ClientErrorController.php), which writes one
 * `ERROR` line to laravel.log. snippets/error-log-triage.sh (bin/eod) then files one
 * de-duped card per distinct error on the app's own board. No new credential.
 *
 * Load it first in the layout <head> (or first import of the bundle), prod only.
 * Capped: 5 reports per page load, each message 500 chars, same message sent once.
 */
(function () {
  var ENDPOINT = '/client-errors';
  var MAX_PER_PAGE = 5;
  var sent = 0;
  var seen = {};

  function show(value) {
    try {
      if (value instanceof Error) { return value.stack || value.message; }
      if (value !== null && typeof value === 'object') { return JSON.stringify(value); }
      return String(value);
    } catch (e) {
      return '[unprintable]';
    }
  }

  function report(kind, message) {
    message = String(message).slice(0, 500);
    var key = kind + message;
    if (sent >= MAX_PER_PAGE || seen[key]) { return; }
    seen[key] = true;
    sent++;
    var body = JSON.stringify({ kind: kind, message: message, url: location.pathname });
    try {
      if (navigator.sendBeacon) {
        navigator.sendBeacon(ENDPOINT, new Blob([body], { type: 'application/json' }));
      } else {
        fetch(ENDPOINT, { method: 'POST', body: body, headers: { 'Content-Type': 'application/json' }, keepalive: true });
      }
    } catch (e) { /* the reporter must never throw */ }
  }

  window.addEventListener('error', function (e) {
    report('error', e.message + ' @ ' + (e.filename || '') + ':' + (e.lineno || 0));
  });

  window.addEventListener('unhandledrejection', function (e) {
    report('unhandledrejection', show(e.reason));
  });

  var original = console.error;
  console.error = function () {
    var parts = [];
    for (var i = 0; i < arguments.length; i++) { parts.push(show(arguments[i])); }
    report('console.error', parts.join(' '));
    return original.apply(console, arguments);
  };
})();
