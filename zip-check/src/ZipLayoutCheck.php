<?php
/**
 * iService update protocol v1, reference implementation.
 * Used by the release workflow and the publisher (SPEC.md section 7).
 * Keep this file PHP 7.4 compatible.
 */

namespace IS\UpdateProtocol;

/**
 * Checks that a release zip has the layout WordPress needs and nothing dangerous.
 */
final class ZipLayoutCheck
{
    const DEFAULT_LIMITS = [
        'max_zip_bytes' => 52428800,        // 50 MiB
        'max_entries' => 10000,
        'max_uncompressed_bytes' => 209715200, // 200 MiB
    ];

    const HEADER_READ_BYTES = 8192; // as WordPress get_file_data()

    /**
     * @param string $updateUriBase e.g. https://updates.iservice.at
     * @param array  $limits        overrides for DEFAULT_LIMITS
     * @return array{main_file: string, entries: int, uncompressed_bytes: int}
     */
    public static function check(string $zipPath, string $slug, string $version, string $updateUriBase, array $limits = []): array
    {
        $limits = array_merge(self::DEFAULT_LIMITS, $limits);

        if (!Identifiers::isSlug($slug) || !Identifiers::isVersion($version)) {
            throw new \InvalidArgumentException('invalid slug or version');
        }

        clearstatcache(true, $zipPath);
        $zipBytes = @filesize($zipPath);
        if ($zipBytes === false) {
            throw new ProtocolError('zip_invalid', 'unreadable');
        }
        if ($zipBytes > $limits['max_zip_bytes']) {
            throw new ProtocolError('zip_too_large');
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::RDONLY) !== true) {
            throw new ProtocolError('zip_invalid');
        }

        try {
            $count = $zip->numFiles;
            if ($count === 0) {
                throw new ProtocolError('zip_invalid', 'empty');
            }
            if ($count > $limits['max_entries']) {
                throw new ProtocolError('too_many_entries');
            }

            $seen = [];
            $total = 0;
            $mainFiles = [];

            for ($i = 0; $i < $count; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    throw new ProtocolError('zip_invalid', "entry $i");
                }
                $name = $stat['name'];

                if (isset($stat['encryption_method']) && $stat['encryption_method'] !== \ZipArchive::EM_NONE) {
                    throw new ProtocolError('encrypted', $name);
                }

                self::checkPath($name, $slug);

                // Case-insensitive: two names that differ only in case collide on macOS and Windows.
                $key = strtolower(rtrim($name, '/'));
                if (isset($seen[$key])) {
                    throw new ProtocolError('duplicate_entry', $name);
                }
                $seen[$key] = true;

                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr)
                    && $opsys === \ZipArchive::OPSYS_UNIX
                    && ((($attr >> 16) & 0170000) === 0120000)) {
                    throw new ProtocolError('symlink', $name);
                }

                $total += (int) $stat['size'];
                if ($total > $limits['max_uncompressed_bytes']) {
                    throw new ProtocolError('too_large_uncompressed');
                }

                if (preg_match('#^' . preg_quote($slug, '#') . '/[^/]+\.php$#D', $name) === 1) {
                    $head = $zip->getFromIndex($i, self::HEADER_READ_BYTES);
                    if (is_string($head) && self::header($head, 'Plugin Name') !== '') {
                        $mainFiles[$name] = $head;
                    }
                }
            }

            if (count($mainFiles) === 0) {
                throw new ProtocolError('no_main_file');
            }
            if (count($mainFiles) > 1) {
                throw new ProtocolError('multiple_main_files', implode(', ', array_keys($mainFiles)));
            }

            $mainFile = (string) array_key_first($mainFiles);
            $head = $mainFiles[$mainFile];
            if (self::header($head, 'Version') !== $version) {
                throw new ProtocolError('version_mismatch');
            }
            if (self::header($head, 'Update URI') !== $updateUriBase . '/' . $slug) {
                throw new ProtocolError('update_uri_mismatch');
            }

            return ['main_file' => $mainFile, 'entries' => $count, 'uncompressed_bytes' => $total];
        } finally {
            $zip->close();
        }
    }

    private static function checkPath(string $name, string $slug): void
    {
        // Printable ASCII only: control characters are dangerous, and non-ASCII names can
        // collide on case-insensitive or Unicode-normalising file systems in ways strtolower() can't see.
        if ($name === '' || strpos($name, '\\') !== false || preg_match('/[^\x20-\x7e]/', $name) === 1) {
            throw new ProtocolError('bad_path', $name);
        }
        if ($name[0] === '/' || preg_match('/^[A-Za-z]:/', $name) === 1) {
            throw new ProtocolError('bad_path', $name);
        }
        $isDir = substr($name, -1) === '/';
        $segments = explode('/', $isDir ? substr($name, 0, -1) : $name);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new ProtocolError('bad_path', $name);
            }
        }
        if ($segments[0] !== $slug || (!$isDir && count($segments) === 1)) {
            throw new ProtocolError('wrong_top_folder', $name);
        }
    }

    /** Reads a plugin header the way WordPress get_file_data() does. */
    public static function header(string $head, string $field): string
    {
        $head = str_replace("\r", "\n", $head);
        if (preg_match('/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote($field, '/') . ':(.*)$/mi', $head, $m) !== 1) {
            return '';
        }
        return trim(preg_replace('/\s*(?:\*\/|\?>).*/', '', $m[1]));
    }
}
