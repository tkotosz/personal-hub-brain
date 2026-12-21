<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** Another name of a memory, one that lives only in the brain ("the Balaton loop"). Kept in the memory's mind. */
final readonly class Alias
{
    public const int LONGEST = 200;

    private function __construct(
        public Mind $mind,
        public Id $id,
        public Id $memoryId,
        public string $name,
        public Maker $madeBy,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self|InvalidValue
    {
        $mind = Row::mind($row, 'mind');
        if ($mind instanceof InvalidValue) {
            return $mind;
        }
        $id = Row::id($row, 'id');
        if ($id instanceof InvalidValue) {
            return $id;
        }
        $memoryId = Row::id($row, 'memory_id');
        if ($memoryId instanceof InvalidValue) {
            return $memoryId;
        }
        $name = self::name($row['alias'] ?? null);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $madeBy = Row::maker($row, 'made_by');
        if ($madeBy instanceof InvalidValue) {
            return $madeBy;
        }

        return new self($mind, $id, $memoryId, $name, $madeBy);
    }

    private static function name(mixed $name): string|InvalidValue
    {
        $name = is_string($name) ? trim($name) : '';
        if ($name === '') {
            return new InvalidValue('alias', 'is empty');
        }

        return mb_strlen($name) > self::LONGEST
            ? new InvalidValue('alias', 'is longer than ' . self::LONGEST . ' characters')
            : $name;
    }

    /** Two names are the same alias whatever their letters' case. */
    public function isNamed(string $name): bool
    {
        return mb_strtolower($this->name) === mb_strtolower(trim($name));
    }

    public function memory(): MemoryRef
    {
        return new MemoryRef($this->mind, $this->memoryId);
    }

    /** @return array<string, mixed> */
    public function toRow(): array
    {
        return [
            'mind' => $this->mind->value,
            'id' => $this->id->asString(),
            'memory_id' => $this->memoryId->asString(),
            'alias' => $this->name,
            'made_by' => $this->madeBy->value,
        ];
    }
}
