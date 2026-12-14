<?php
/**
 * Command line wrapper around ZipLayoutCheck (SPEC.md section 7).
 *
 *   php zip-check.php <zip> <slug> <version> [--update-uri-base=URL] [--limits=JSON]
 *
 * Exit codes:
 *   0  the zip passes; prints {"result":"ok",...} as JSON
 *   1  the zip fails; prints {"result":"<error code>","detail":"..."} as JSON
 *   2  wrong usage (bad arguments, invalid slug or version, missing ext-zip)
 *
 * Keep this file PHP 7.4 compatible, like the files in src/.
 */

declare(strict_types=1);

use IS\UpdateProtocol\ProtocolError;
use IS\UpdateProtocol\ZipLayoutCheck;

require __DIR__ . '/src/ProtocolError.php';
require __DIR__ . '/src/Identifiers.php';
require __DIR__ . '/src/ZipLayoutCheck.php';

const DEFAULT_UPDATE_URI_BASE = 'https://updates.iservice.at';

function usage(string $message): void
{
    fwrite(STDERR, $message . "\n");
    fwrite(STDERR, "Usage: php zip-check.php <zip> <slug> <version> [--update-uri-base=URL] [--limits=JSON]\n");
    exit(2);
}

function out(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
}

if (!class_exists('ZipArchive')) {
    usage('The PHP zip extension is required.');
}

$positional = [];
$updateUriBase = DEFAULT_UPDATE_URI_BASE;
$limits = [];

foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--update-uri-base=') === 0) {
        $updateUriBase = substr($arg, strlen('--update-uri-base='));
    } elseif (strpos($arg, '--limits=') === 0) {
        $limits = json_decode(substr($arg, strlen('--limits=')), true);
        if (!is_array($limits)) {
            usage('--limits must be a JSON object.');
        }
    } elseif (strpos($arg, '--') === 0) {
        usage("Unknown option $arg");
    } else {
        $positional[] = $arg;
    }
}

if (count($positional) !== 3) {
    usage('Expected exactly three arguments.');
}
[$zip, $slug, $version] = $positional;

try {
    $result = ZipLayoutCheck::check($zip, $slug, $version, $updateUriBase, $limits);
} catch (ProtocolError $e) {
    out(['result' => $e->errorCode(), 'detail' => $e->getMessage()]);
    exit(1);
} catch (\InvalidArgumentException $e) {
    usage($e->getMessage());
}

out(['result' => 'ok'] + $result);
exit(0);
