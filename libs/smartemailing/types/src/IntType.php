<?php

declare (strict_types=1);
namespace FapiMember\Library\SmartEmailing\Types;

use FapiMember\Library\SmartEmailing\Types\Helpers\ExtractableHelpers;
abstract class IntType implements ExtractableTypeInterface
{
    /**
     * @param mixed $value
     */
    final public static function from($value): int
    {
        if (\is_int($value) || (\is_string($value) && \preg_match('#^[+-]?[0-9]+$#D', $value))) {
            return (int) $value;
        }
        $numeric = \is_float($value) || (\is_string($value) && \preg_match('#^[+-]?([0-9]++\.?[0-9]*|\.[0-9]+)$#D', $value));
        if ($numeric && (int) $value === (int) \ceil(\abs((float) $value))) {
            return (int) $value;
        }
        throw new InvalidTypeException('Expected int.');
    }
    final public static function fromOrNull(mixed $value, bool $nullIfInvalid = \false): ?int
    {
        if ($value === null) {
            return null;
        }
        try {
            return self::from($value);
        } catch (InvalidTypeException $e) {
            if ($nullIfInvalid) {
                return null;
            }
            throw $e;
        }
    }
    /**
     * @param array<mixed>|\ArrayAccess<mixed, mixed> $data
     * @throws \SmartEmailing\Types\InvalidTypeException
     */
    final public static function extract($data, string $key): int
    {
        $value = ExtractableHelpers::extractValue($data, $key);
        try {
            return self::from($value);
        } catch (InvalidTypeException $e) {
            throw $e->wrap(esc_html($key));
        }
    }
    /**
     * @param array<mixed>|\ArrayAccess<mixed, mixed> $data
     * @throws \SmartEmailing\Types\InvalidTypeException
     */
    final public static function extractOrNull($data, string $key, bool $nullIfInvalid = \false): ?int
    {
        $value = ExtractableHelpers::extractValueOrNull($data, $key);
        if ($value === null) {
            return null;
        }
        try {
            return self::fromOrNull($value, $nullIfInvalid);
        } catch (InvalidTypeException $exception) {
            throw $exception->wrap(esc_html($key));
        }
    }
}
