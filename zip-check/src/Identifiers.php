<?php
/**
 * iService update protocol v1, reference implementation.
 * Keep this file PHP 7.4 compatible: the base plugin carries a copy.
 */

namespace IS\UpdateProtocol;

/**
 * Syntax rules for identifiers (SPEC.md section 2).
 *
 * All patterns use the D modifier: without it, "$" also matches before a
 * trailing newline and "is-base\n" would pass.
 */
final class Identifiers
{
    const SLUG = '/^[a-z0-9-]{1,64}$/D';

    /** Versions the pipeline produces and manifests carry: X.Y.Z or X.Y.Z-(alpha|beta|rc).N */
    const VERSION = '/^(0|[1-9][0-9]{0,4})\.(0|[1-9][0-9]{0,4})\.(0|[1-9][0-9]{0,4})(-(alpha|beta|rc)\.[1-9][0-9]{0,3})?$/D';

    /** Versions a site reports (installed plugins, WordPress, PHP): looser, only logged and compared. */
    const REPORTED_VERSION = '/^[0-9][0-9A-Za-z._+-]{0,31}$/D';

    const KID = '/^[a-z0-9-]{1,32}$/D';

    const SITE_KEY = '/^isk_([1-9][0-9]{0,9})_([0-9a-f]{64})$/D';

    const KEY_HASH = '/^sha256:[0-9a-f]{64}$/D';

    const SHA256 = '/^[0-9a-f]{64}$/D';

    const SITE_ID_MAX = 2147483647;

    public static function isSlug($value): bool
    {
        return is_string($value) && preg_match(self::SLUG, $value) === 1;
    }

    public static function isVersion($value): bool
    {
        return is_string($value) && preg_match(self::VERSION, $value) === 1;
    }

    public static function isReportedVersion($value): bool
    {
        return is_string($value) && preg_match(self::REPORTED_VERSION, $value) === 1;
    }

    public static function isKid($value): bool
    {
        return is_string($value) && preg_match(self::KID, $value) === 1;
    }

    public static function isSiteId($value): bool
    {
        return is_int($value) && $value >= 1 && $value <= self::SITE_ID_MAX;
    }

    public static function isKeyHash($value): bool
    {
        return is_string($value) && preg_match(self::KEY_HASH, $value) === 1;
    }

    public static function isSha256($value): bool
    {
        return is_string($value) && preg_match(self::SHA256, $value) === 1;
    }
}
