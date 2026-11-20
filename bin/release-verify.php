<?php
declare(strict_types=1);

/**
 * bin/release-verify.php — one command to gate a release.
 *
 *   php bin/release-verify.php
 *   php bin/release-verify.php --base=http://127.0.0.1:8000
 *   php bin/release-verify.php --gateways
 *
 * Steps:
 *   1. Static audit (syntax, routes, references, security checks).
 *   2. Booking + payment regression suite (spins up its own PHP server).
 *   3. Compiled CSS bundle is not stale.
 *   4. Accessibility audit (axe) when a server is reachable; skipped otherwise.
 *   5. Optional live gateway check (--gateways), which needs provider access.
 *
 * Exit code 0 only when every executed step passes.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
$options = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--')) {
        [$key, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, '1');
        $options[$key] = $value;
    }
}

$base = rtrim((string) ($options['base'] ?? 'http://127.0.0.1:8000'), '/');
$withGateways = isset($options['gateways']);
$failures = [];

function runStep(string $label, string $command, string $cwd): bool
{
    echo "\n== {$label} ==\n";
    $previous = getcwd();
    chdir($cwd);
    passthru($command, $code);
    chdir($previous);
    if ($code !== 0) {
        echo "-> FAILED ({$label})\n";
    }
    return $code === 0;
}

$steps = [
    ['Static audit', 'php tests/v5-stabilization-audit.php'],
    ['Booking + payment regression', 'php tests/booking-payment-test.php'],
    ['CSS bundle freshness', 'php bin/build-assets.php --check'],
];

if ($withGateways) {
    $steps[] = ['Gateway connectivity', 'php bin/check-gateways.php'];
}

foreach ($steps as [$label, $command]) {
    if (!runStep($label, $command, $root)) {
        $failures[] = $label;
    }
}

echo "\n== Accessibility audit ==\n";
$reachable = @file_get_contents($base . '/', false, stream_context_create([
    'http' => ['timeout' => 4, 'ignore_errors' => true],
])) !== false;

if (!$reachable) {
    echo "SKIP  No server reachable at {$base}. Start one, then re-run with --base=<url>.\n";
} else {
    $node = trim((string) shell_exec('node --version 2>&1'));
    if (!str_starts_with($node, 'v')) {
        echo "SKIP  Node.js is not available in PATH; cannot run the axe audit.\n";
    } else {
        $previous = getcwd();
        chdir($root);
        passthru('node bin/a11y-audit.js ' . escapeshellarg($base), $code);
        chdir($previous);
        if ($code !== 0) {
            echo "-> FAILED (Accessibility audit)\n";
            $failures[] = 'Accessibility audit';
        }
    }
}

echo "\n" . str_repeat('-', 42) . "\n";
if ($failures) {
    echo 'RELEASE BLOCKED: ' . implode(', ', $failures) . "\n";
    exit(1);
}
echo "RELEASE OK — all executed checks passed.\n";
if (!$withGateways) {
    echo "Note: gateway connectivity was not checked (re-run with --gateways).\n";
}
exit(0);
