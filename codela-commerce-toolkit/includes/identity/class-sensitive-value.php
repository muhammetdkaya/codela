<?php
/**
 * SensitiveValue — a short-lived, leak-resistant wrapper around a decrypted
 * identity/tax number (P1.3).
 *
 * The plaintext lives only inside this object and is handed out only via
 * reveal(). Every implicit stringification / serialization / debug path is
 * overridden to redact, so an accidental echo, var_dump(), error_log(),
 * wp_json_encode() or serialize() can never leak the value. Serialization is
 * refused loudly to catch misuse in development.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

defined( 'ABSPATH' ) || defined( 'CODELA_IDENTITY_TESTING' ) || exit;

final class SensitiveValue implements \JsonSerializable {

    public const REDACTED = '[redacted identity value]';

    /** @var string */
    private $value;

    public function __construct( string $value ) {
        $this->value = $value;
    }

    /**
     * The only accessor that returns the real plaintext. Callers must use the
     * result immediately and never persist/log it.
     */
    public function reveal() : string {
        return $this->value;
    }

    /** Length of the underlying value without exposing it (for validation UX). */
    public function length() : int {
        return strlen( $this->value );
    }

    public function is_empty() : bool {
        return '' === $this->value;
    }

    public function __toString() : string {
        return self::REDACTED;
    }

    public function __debugInfo() : array {
        return [ 'value' => self::REDACTED ];
    }

    public function jsonSerialize() : string {
        return self::REDACTED;
    }

    public function __sleep() : array {
        throw new \LogicException( 'SensitiveValue must not be serialized.' );
    }

    public function __serialize() : array {
        throw new \LogicException( 'SensitiveValue must not be serialized.' );
    }

    public function __wakeup() : void {
        throw new \LogicException( 'SensitiveValue must not be unserialized.' );
    }
}
