<?php

declare (strict_types=1);
namespace FapiMember\Library\SmartEmailing\Types;

use ReflectionClass;
use ReflectionClassConstant;
abstract class Enum
{
    /**
     * @var mixed
     */
    private $value;
    /**
     * @var array<static> indexed by enum and value
     */
    private static array $instances = [];
    /**
     * @var array<string, mixed>
     */
    private static array $availableValues = [];
    final private function __construct(mixed $value)
    {
        static::checkValue($value);
        $this->value = $value;
    }
    /**
     * @return static
     */
    final public static function get(mixed $value): self
    {
        self::checkValue($value);
        $index = \sprintf('%s::%s', static::class, self::getValueIndex($value));
        if (!isset(self::$instances[$index])) {
            self::$instances[$index] = new static($value);
        }
        return self::$instances[$index];
    }
    public function getValue(): mixed
    {
        return $this->value;
    }
    public function equals(self $that): bool
    {
        $this->checkSameEnum($that);
        return $this === $that;
    }
    public function equalsValue(mixed $value): bool
    {
        return $this->getValue() === $value;
    }
    /**
     * @throws \Exception
     */
    public static function checkValue(mixed $value): void
    {
        if (!\is_subclass_of(static::class, self::class)) {
            throw new \Exception(\sprintf('"%s" is not a subclass of "%s"', static::class, self::class));
        }
        if (!static::isValidValue($value)) {
            throw new InvalidTypeException(\sprintf('Invalid value for %s.', static::class));
        }
    }
    /**
     * @return array<mixed>
     */
    public static function getAvailableValues(): array
    {
        $index = static::class;
        if (!isset(self::$availableValues[$index])) {
            $availableValues = self::getEnumConstants();
            static::checkAvailableValues($availableValues);
            self::$availableValues[$index] = $availableValues;
        }
        return self::$availableValues[$index];
    }
    /**
     * @return array<static>
     */
    public static function getAvailableEnums(): array
    {
        $values = static::getAvailableValues();
        $out = [];
        foreach ($values as $value) {
            $out[$value] = static::get($value);
        }
        return $out;
    }
    public static function isValidValue(mixed $value): bool
    {
        return \in_array($value, self::getAvailableValues(), \true);
    }
    protected function checkSameEnum(self $that): void
    {
        if (\get_class($that) !== static::class) {
            throw new InvalidTypeException(\sprintf('Expected another instance of %s.', static::class));
        }
    }
    /**
     * @param array<mixed> $availableValues
     */
    protected static function checkAvailableValues(array $availableValues): void
    {
        $index = [];
        foreach ($availableValues as $value) {
            self::checkType($value);
            $key = self::getValueIndex($value);
            if (isset($index[$key])) {
                throw new InvalidTypeException(\sprintf('Duplicate enum value in %s.', static::class));
            }
            $index[$key] = \true;
        }
    }
    private static function checkType(mixed $value): void
    {
        if (\is_scalar($value) || $value === null) {
            return;
        }
        throw new InvalidTypeException('Expected a scalar enum value or null.');
    }
    /**
     * @param \ReflectionClass<static> $classReflection
     * @return array<int, \ReflectionClassConstant>
     */
    private static function getDeclaredConstants(ReflectionClass $classReflection): array
    {
        $constants = $classReflection->getReflectionConstants();
        $className = $classReflection->getName();
        return \array_filter($constants, static fn(ReflectionClassConstant $constant): bool => $constant->getDeclaringClass()->getName() === $className);
    }
    private static function getValueIndex(mixed $value): string
    {
        $type = \gettype($value);
        return $value . \sprintf('[%s]', $type);
    }
    /**
     * @return array<string, mixed>
     */
    private static function getEnumConstants(): array
    {
        $classReflection = new ReflectionClass(static::class);
        $declaredConstants = self::getDeclaredConstants($classReflection);
        $declaredPublicConstants = \array_filter($declaredConstants, static fn(ReflectionClassConstant $constant): bool => $constant->isPublic());
        $out = [];
        foreach ($declaredPublicConstants as $publicConstant) {
            \assert($publicConstant instanceof \ReflectionClassConstant);
            $out[$publicConstant->getName()] = $publicConstant->getValue();
        }
        return $out;
    }
}
