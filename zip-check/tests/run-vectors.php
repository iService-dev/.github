<?php
/**
 * Runs the protocol's zip vectors (vectors/zips.json) against zip-check.php,
 * the way the release workflow calls it: as a separate process.
 *
 *   php zip-check/tests/run-vectors.php [path/to/zip-check.php]
 *
 * Exit code 0 when every case passes.
 */

declare(strict_types=1);

$wrapper = $argv[1] ?? __DIR__ . '/../zip-check.php';
$vectorDir = __DIR__ . '/../vectors';
$vectors = json_decode((string) file_get_contents($vectorDir . '/zips.json'), true, 512, JSON_THROW_ON_ERROR);
$context = $vectors['context'];

$passed = 0;
$failed = [];

foreach ($vectors['cases'] as $case) {
    $cmd = [
        PHP_BINARY,
        $wrapper,
        $vectorDir . '/' . $case['file'],
        $context['slug'],
        $context['version'],
        '--update-uri-base=' . $context['update_uri_base'],
    ];
    if (isset($case['limits'])) {
        $cmd[] = '--limits=' . json_encode($case['limits']);
    }

    $output = [];
    $code = 0;
    exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $output, $code);
    $json = json_decode(implode("\n", $output), true);
    $actual = is_array($json) ? (string) ($json['result'] ?? '') : 'unparsable output: ' . implode(' ', $output);

    $expectedCode = $case['expect'] === 'ok' ? 0 : 1;
    $problems = [];
    if ($actual !== $case['expect']) {
        $problems[] = "expected {$case['expect']}, got $actual";
    }
    if ($code !== $expectedCode) {
        $problems[] = "expected exit code $expectedCode, got $code";
    }
    if (isset($case['main_file']) && (($json['main_file'] ?? null) !== $case['main_file'])) {
        $problems[] = "expected main_file {$case['main_file']}, got " . var_export($json['main_file'] ?? null, true);
    }

    if ($problems === []) {
        $passed++;
    } else {
        $failed[] = "FAIL {$case['name']}: " . implode('; ', $problems);
    }
}

if ($failed !== []) {
    echo implode("\n", $failed), "\n\n";
}
printf("zip vectors: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
