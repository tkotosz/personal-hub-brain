<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/**
 * JSON values in one shape, so the same value is always written the same way: objects' keys
 * sorted (the database's JSON keeps them in its own order). Lists keep their order.
 */
final class Json
{
    private function __construct()
    {
    }

    public static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        $canonical = array_map(self::canonical(...), $value);
        if (!array_is_list($canonical)) {
            ksort($canonical, SORT_STRING);
        }

        return $canonical;
    }

    /**
     * An object's properties, in that shape: what a memory's or a reference's JSON holds.
     *
     * @param array<mixed> $object
     * @return array<string, mixed>
     */
    public static function object(array $object): array
    {
        $canonical = [];
        foreach ($object as $key => $value) {
            $canonical[(string) $key] = self::canonical($value);
        }
        ksort($canonical, SORT_STRING);

        return $canonical;
    }
}
