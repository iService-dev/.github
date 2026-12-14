<?php
/**
 * Writes the release version into the `Version:` header of a plugin's main file.
 * Used on the packaged copy only; the repository is never changed.
 *
 *   php set-version.php <main-file> <version>
 *
 * Changes the first `Version:` header in the first 8192 bytes (where WordPress
 * get_file_data() reads headers), keeps the line's prefix, a trailing comment
 * end and the line ending. Exit code 1 when there is no such header.
 *
 * Keep this script in sync with the embedded copy in
 * .github/workflows/wp-plugin-release.yml: run `php tools/embed.php`.
 */

declare(strict_types=1);

if ($argc !== 3) {
    fwrite(STDERR, "usage: php set-version.php <main-file> <version>\n");
    exit(2);
}
[, $file, $version] = $argv;

$code = file_get_contents($file);
if ($code === false) {
    fwrite(STDERR, "Cannot read $file\n");
    exit(1);
}

$head = substr($code, 0, 8192);
$pattern = '/^((?:[ \t]*<\?php)?[ \t\/*#@]*Version:[ \t]*)[^\r\n]*?([ \t]*(?:\*\/[^\r\n]*)?)(?=\r?$)/mi';
$new = preg_replace_callback(
    $pattern,
    static function (array $m) use ($version): string {
        $prefix = preg_match('/[ \t]$/', $m[1]) === 1 ? $m[1] : $m[1] . ' ';
        return $prefix . $version . $m[2];
    },
    $head,
    1,
    $count
);

if ($new === null || $count !== 1) {
    fwrite(STDERR, "No 'Version:' header in the first 8192 bytes of $file\n");
    exit(1);
}

file_put_contents($file, $new . substr($code, 8192));
