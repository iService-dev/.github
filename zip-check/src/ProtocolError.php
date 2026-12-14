<?php
/**
 * iService update protocol v1, reference implementation.
 * Keep this file PHP 7.4 compatible: the base plugin carries a copy.
 */

namespace IS\UpdateProtocol;

/**
 * Every protocol failure. errorCode() is one of the codes listed in SPEC.md;
 * the test vectors compare against it, so implementations must use the same codes.
 */
final class ProtocolError extends \RuntimeException
{
    /** @var string */
    private $errorCode;

    public function __construct(string $errorCode, string $detail = '')
    {
        parent::__construct($detail === '' ? $errorCode : $errorCode . ': ' . $detail);
        $this->errorCode = $errorCode;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
