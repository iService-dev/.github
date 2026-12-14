<?php
/**
 * Embeds the release tools (scripts/, zip-check/) into the reusable workflow.
 *
 *   php tools/embed.php          rewrite the block in the workflow
 *   php tools/embed.php --check  exit 1 if the workflow is out of date (CI)
 *
 * Why embedded: a reusable workflow can't load files from its own repository
 * at the commit the caller pinned (a `uses:` ref can't be an expression, and
 * the plugin repos' GITHUB_TOKEN can't check out this private repository).
 * Embedding keeps the zip check and the version logic at exactly the pinned
 * workflow SHA. The files in scripts/ and zip-check/ stay the source of truth
 * and carry their own tests.
 */

declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const WORKFLOW = ROOT . '/.github/workflows/wp-plugin-release.yml';
const FILES = [
    'scripts/next-version.sh',
    'scripts/set-version.php',
    'zip-check/zip-check.php',
    'zip-check/src/ProtocolError.php',
    'zip-check/src/Identifiers.php',
    'zip-check/src/ZipLayoutCheck.php',
];
const BEGIN = '# BEGIN EMBEDDED FILES';
const END = '# END EMBEDDED FILES';
const EOF_MARKER = 'IS_RELEASE_TOOLS_EOF';

$check = in_array('--check', $argv, true);
$workflow = (string) file_get_contents(WORKFLOW);

if (preg_match('/^( *)' . preg_quote(BEGIN, '/') . '\n.*?^ *' . preg_quote(END, '/') . '$/ms', $workflow, $m, PREG_OFFSET_CAPTURE) !== 1) {
    fwrite(STDERR, "Markers not found in " . WORKFLOW . "\n");
    exit(1);
}
$indent = $m[1][0];

$lines = [BEGIN, 't="$RUNNER_TEMP/release-tools"'];
$dirs = array_values(array_unique(array_map('dirname', FILES)));
$lines[] = 'mkdir -p ' . implode(' ', array_map(static fn (string $d): string => '"$t/' . $d . '"', $dirs));
foreach (FILES as $file) {
    $content = (string) file_get_contents(ROOT . '/' . $file);
    if (strpos($content, '${{') !== false || strpos($content, EOF_MARKER) !== false) {
        fwrite(STDERR, "$file contains '\${{' or the heredoc marker and can't be embedded.\n");
        exit(1);
    }
    if (substr($content, -1) !== "\n") {
        $content .= "\n";
    }
    $lines[] = "cat > \"\$t/$file\" <<'" . EOF_MARKER . "'";
    foreach (explode("\n", substr($content, 0, -1)) as $line) {
        $lines[] = rtrim($line, " \t\r") === '' ? '' : $line;
    }
    $lines[] = EOF_MARKER;
}
$lines[] = END;

$block = implode("\n", array_map(static fn (string $l): string => $l === '' ? '' : $indent . $l, $lines));
$updated = substr_replace($workflow, $block, $m[0][1], strlen($m[0][0]));

if ($check) {
    if ($updated !== $workflow) {
        fwrite(STDERR, "The embedded release tools in .github/workflows/wp-plugin-release.yml are out of date. Run: php tools/embed.php\n");
        exit(1);
    }
    echo "Embedded release tools are up to date.\n";
    exit(0);
}

file_put_contents(WORKFLOW, $updated);
echo "Embedded " . count(FILES) . " files into .github/workflows/wp-plugin-release.yml\n";
