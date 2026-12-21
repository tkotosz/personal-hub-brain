<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Propose;

use App\Application\ProposeMemory\Data\MemoryProposal;
use JsonException;
use Safe\Exceptions\FilesystemException;

use function Safe\file_get_contents;
use function Safe\json_encode;

/**
 * The lines of a file of proposals read: each non-empty line a JSON object in the shape of GraphQL's
 * `ProposeBrainMemoryInput` (enum values as GraphQL names), by its line number; a line that is not
 * one is the problem with it. The proposal's values are checked later, as any proposal is.
 */
final class ProposalLines
{
    private function __construct()
    {
    }

    /**
     * @return array<int, MemoryProposal|string>|string each line's proposal or problem by its number, or what is
     *     wrong with the file
     */
    public static function in(string $file): array|string
    {
        if (!is_file($file) || !is_readable($file)) {
            return "{$file} can't be read";
        }
        try {
            $text = file_get_contents($file);
        } catch (FilesystemException) {
            return "{$file} can't be read";
        }
        $lines = [];
        foreach (explode("\n", $text) as $index => $line) {
            if (trim($line) !== '') {
                $lines[$index + 1] = self::proposal($line);
            }
        }

        return $lines;
    }

    private static function proposal(string $line): MemoryProposal|string
    {
        try {
            $json = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            return "is no JSON: {$e->getMessage()}";
        }
        if (!is_array($json) || ($json !== [] && array_is_list($json))) {
            return 'is not a JSON object';
        }
        $source = $json['source'] ?? null;
        if (!is_array($source) || ($source !== [] && array_is_list($source))) {
            return 'source is not an object with service and recordId';
        }
        $text = [
            'proposalId' => $json['proposalId'] ?? null,
            'service' => $source['service'] ?? null,
            'recordId' => $source['recordId'] ?? null,
            'change' => $json['change'] ?? null,
            'kind' => $json['kind'] ?? null,
        ];
        foreach ($text as $name => $value) {
            if (!is_string($value)) {
                return "{$name} is missing or is not text";
            }
        }
        foreach (['title', 'happenedFrom', 'happenedTo', 'evidence'] as $name) {
            if (isset($json[$name]) && !is_string($json[$name])) {
                return "{$name} is not text";
            }
        }
        $shape = $json['happenedShape'] ?? null;

        return new MemoryProposal(
            self::string($text['proposalId']),
            self::string($text['service']),
            self::string($text['recordId']),
            strtolower(self::string($text['change'])),
            strtolower(self::string($text['kind'])),
            title: self::optional($json, 'title'),
            happenedFrom: self::optional($json, 'happenedFrom'),
            happenedTo: self::optional($json, 'happenedTo'),
            happenedShape: $shape === null || is_string($shape) ? $shape : json_encode($shape),
            properties: $json['properties'] ?? null,
            smallCopy: $json['smallCopy'] ?? null,
            aliases: $json['aliases'] ?? null,
            evidence: self::optional($json, 'evidence'),
        );
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** @param array<mixed> $json */
    private static function optional(array $json, string $name): ?string
    {
        return is_string($json[$name] ?? null) ? $json[$name] : null;
    }
}
