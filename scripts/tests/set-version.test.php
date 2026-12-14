<?php
/**
 * Tests for scripts/set-version.php. The result is read back with
 * ZipLayoutCheck::header(), the same reader the zip check uses.
 *
 *   php scripts/tests/set-version.test.php
 */

declare(strict_types=1);

require __DIR__ . '/../../zip-check/src/ZipLayoutCheck.php';

use IS\UpdateProtocol\ZipLayoutCheck;

$script = __DIR__ . '/../set-version.php';
$tmp = tempnam(sys_get_temp_dir(), 'set-version');

$cases = [
    'docblock' => ["<?php\n/**\n * Plugin Name: Demo\n * Version: 1.0.8\n * Author: iService\n */\n", "<?php\n/**\n * Plugin Name: Demo\n * Version: 2.0.0\n * Author: iService\n */\n"],
    'crlf' => ["<?php\r\n/**\r\n * Plugin Name: Demo\r\n * Version: 1.0.8\r\n */\r\n", "<?php\r\n/**\r\n * Plugin Name: Demo\r\n * Version: 2.0.0\r\n */\r\n"],
    'trailing_spaces' => ["<?php\n/*\nPlugin Name: Demo\nVersion:   0.1   \n*/\n", "<?php\n/*\nPlugin Name: Demo\nVersion:   2.0.0   \n*/\n"],
    'comment_end_on_line' => ["<?php /* Plugin Name: Demo\n Version: 1.2 */\n", "<?php /* Plugin Name: Demo\n Version: 2.0.0 */\n"],
    'hash_comment' => ["<?php\n# Plugin Name: Demo\n# Version: 3\n", "<?php\n# Plugin Name: Demo\n# Version: 2.0.0\n"],
    'lowercase_header' => ["<?php\n/*\n * Plugin Name: Demo\n * version: 1.0.0\n */\n", "<?php\n/*\n * Plugin Name: Demo\n * version: 2.0.0\n */\n"],
    'only_first_header' => ["<?php\n/*\n * Plugin Name: Demo\n * Version: 1.0.0\n */\n// Version: keep\n", "<?php\n/*\n * Plugin Name: Demo\n * Version: 2.0.0\n */\n// Version: keep\n"],
    'not_requires_line' => ["<?php\n/*\n * Plugin Name: Demo\n * Requires PHP: 8.3\n * Version: 1.0.0\n */\n", "<?php\n/*\n * Plugin Name: Demo\n * Requires PHP: 8.3\n * Version: 2.0.0\n */\n"],
    'empty_value' => ["<?php\n/*\n * Plugin Name: Demo\n * Version:\n */\n", "<?php\n/*\n * Plugin Name: Demo\n * Version: 2.0.0\n */\n"],
    'no_header' => ["<?php\n/*\n * Plugin Name: Demo\n */\n", null],
    'header_after_8192_bytes' => ["<?php\n/*\n * Plugin Name: Demo\n */\n" . str_repeat("//\n", 3000) . "// Version: 1.0.0\n", null],
];

$passed = 0;
$failed = 0;
foreach ($cases as $name => [$input, $expected]) {
    file_put_contents($tmp, $input);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($tmp) . ' 2.0.0 2>/dev/null', $out, $code);
    $actual = file_get_contents($tmp);
    if ($expected === null) {
        $ok = $code === 1 && $actual === $input;
    } else {
        $ok = $code === 0 && $actual === $expected && ZipLayoutCheck::header(substr($actual, 0, 8192), 'Version') === '2.0.0';
    }
    if ($ok) {
        $passed++;
    } else {
        $failed++;
        echo "FAIL $name (exit $code)\n" . var_export($actual, true) . "\n";
    }
}
unlink($tmp);

printf("set-version: %d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
