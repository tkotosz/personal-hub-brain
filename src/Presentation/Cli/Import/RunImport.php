<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Import;

use App\Application\ImportMemories\Data\Imported;
use App\Application\ImportMemories\Data\RowsToImport;
use App\Application\ImportMemories\Error\AlreadyTaken;
use App\Application\ImportMemories\ImportMemories;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowKey;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use JsonException;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/** The file read and its rows imported by the system; each refusal told as the command's failure. */
final readonly class RunImport
{
    private const array TABLES = ['memories', 'notes', 'aliases', 'references', 'links'];

    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ImportInput $input): Outcome
    {
        $rows = self::rowsIn($input->file);
        if (is_string($rows)) {
            return Outcome::invalid(['file' => $rows]);
        }
        $imported = $this->pipelines->run(ImportMemories::class, new RowsToImport(
            new By(Maker::System, $input->context, $input->reason),
            $rows['memories'],
            $rows['notes'],
            $rows['aliases'],
            $rows['references'],
            $rows['links'],
            $input->dryRun,
        ));

        return match (true) {
            $imported instanceof Imported => Outcome::success(self::told($imported)),
            $imported instanceof InvalidValue => Outcome::failure("{$imported->field} {$imported->problem}"),
            $imported instanceof AlreadyTaken => Outcome::failure(
                "Already there: the {$imported->what} {$imported->ref}",
            ),
            $imported instanceof NotFound => Outcome::failure(
                "Not there: the {$imported->what} {$imported->ref}, in the file or in the brain",
            ),
            $imported instanceof ChangedMeanwhile => Outcome::failure(
                'Changed meanwhile: ' . implode(', ', array_map(
                    static fn (RowKey $row): string => $row->asString(),
                    $imported->rows,
                )),
            ),
            $imported instanceof BrokenPipe => throw new RuntimeException(
                'The import could not be recorded',
                0,
                $imported->exception,
            ),
        };
    }

    /** @return array<string, list<array<string, mixed>>>|string the rows by table, or what is wrong with the file */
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
        if (!is_array($decoded) || array_diff(array_keys($decoded), self::TABLES) !== []) {
            return 'must be an object of ' . implode(', ', self::TABLES) . ', each a list of rows';
        }
        $rows = [];
        foreach (self::TABLES as $table) {
            $list = $decoded[$table] ?? [];
            if (!is_array($list) || !array_is_list($list)) {
                return "{$table} must be a list of rows";
            }
            $rows[$table] = [];
            foreach ($list as $n => $row) {
                if (!is_array($row) || ($row !== [] && array_is_list($row))) {
                    return "{$table}[{$n}] must be an object (column → value)";
                }
                /** @var array<string, mixed> $row */
                $rows[$table][] = $row;
            }
        }

        return $rows;
    }

    private static function told(Imported $imported): string
    {
        $what = "{$imported->memories} memories, {$imported->notes} notes, {$imported->aliases} aliases, "
            . "{$imported->references} references, {$imported->links} links";

        return $imported->action === null
            ? "Dry run: {$what} would be imported; nothing recorded."
            : "Imported {$what} as action {$imported->action->asString()}.";
    }
}
