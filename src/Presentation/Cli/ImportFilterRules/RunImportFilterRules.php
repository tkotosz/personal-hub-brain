<?php

declare(strict_types=1);

namespace App\Presentation\Cli\ImportFilterRules;

use App\Application\ImportFilterRules\Data\FilterRulesImported;
use App\Application\ImportFilterRules\Data\RulesToImport;
use App\Application\ImportFilterRules\Error\RulesRefused;
use App\Application\ImportFilterRules\ImportFilterRules;
use App\Application\Shared\Data\By;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowKey;
use App\Domain\Memory\Maker;
use JsonException;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/** The file read and its rules imported by the system; the problems, the counts or the refusal told. */
final readonly class RunImportFilterRules
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ImportFilterRulesInput $input): Outcome
    {
        $rows = self::rowsIn($input->file);
        if (is_string($rows)) {
            return Outcome::invalid(['file' => $rows]);
        }
        $imported = $this->pipelines->run(
            ImportFilterRules::class,
            new RulesToImport(new By(Maker::System, 'brain:import-filter-rules'), $rows, $input->dryRun),
        );

        return match (true) {
            $imported instanceof FilterRulesImported => Outcome::success(self::told($imported)),
            $imported instanceof RulesRefused => Outcome::failure(
                'Nothing imported: ' . implode('; ', $imported->problems),
            ),
            $imported instanceof ChangedMeanwhile => Outcome::failure(
                'Changed meanwhile: ' . implode(', ', array_map(
                    static fn (RowKey $row): string => $row->asString(),
                    $imported->rows,
                )),
            ),
            $imported instanceof BrokenPipe => throw new RuntimeException(
                'The filter rules could not be imported',
                0,
                $imported->exception,
            ),
        };
    }

    /** @return list<array<string, mixed>>|string the rows, or what is wrong with the file */
    private static function rowsIn(string $file): array|string
    {
        if (!is_file($file) || !is_readable($file)) {
            return "{$file} can't be read";
        }
        try {
            $decoded = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        } catch (FilesystemException) {
            return "{$file} can't be read";
        } catch (JsonException $e) {
            return "{$file} is no JSON: {$e->getMessage()}";
        }
        if (!is_array($decoded) || !array_is_list($decoded)) {
            return 'must be a list of rules';
        }
        $rows = [];
        foreach ($decoded as $n => $row) {
            if (!is_array($row) || ($row !== [] && array_is_list($row))) {
                return "[{$n}] must be an object (column → value)";
            }
            /** @var array<string, mixed> $row */
            $rows[] = $row;
        }

        return $rows;
    }

    private static function told(FilterRulesImported $imported): string
    {
        return $imported->action === null
            ? "Dry run: {$imported->rules} filter rules would be imported; nothing recorded."
            : "Imported {$imported->rules} filter rules as action {$imported->action->asString()};"
                . " {$imported->settled} held proposals decided.";
    }
}
