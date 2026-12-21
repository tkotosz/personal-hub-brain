<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Presentation\Cli\Propose\ProposeInput;
use App\Presentation\Cli\Propose\RunPropose;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Console\Message;
use Turnout\Console\Outcome;
use Webmozart\Assert\Assert;

use function Safe\file_put_contents;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * The steps of the console command `brain:propose` (features/propose_from_file.feature): the
 * command's own steps run on the application's container, as a use case's are.
 */
final class ProposeFromFileContext implements Context
{
    private ?string $file = null;

    private ?Outcome $outcome = null;

    public function __construct(private readonly RunPropose $command)
    {
    }

    public function __destruct()
    {
        if ($this->file !== null) {
            unlink($this->file);
        }
    }

    #[Given('a file of proposals with the lines:')]
    public function aFileOfProposals(PyStringNode $lines): void
    {
        $this->file ??= tempnam(sys_get_temp_dir(), 'brain-propose');
        file_put_contents($this->file, $lines->getRaw() . "\n");
    }

    #[When('the command proposes the file')]
    public function theCommandProposesTheFile(): void
    {
        $this->outcome = ($this->command)(new ProposeInput($this->path()));
    }

    #[When('the command checks the file with a dry run')]
    public function theCommandChecksTheFile(): void
    {
        $this->outcome = ($this->command)(new ProposeInput($this->path(), true));
    }

    #[Then('the command succeeds, saying:')]
    public function theCommandSucceeds(PyStringNode $text): void
    {
        $this->says(Outcome::SUCCESS, $text);
    }

    #[Then('the command fails, saying:')]
    public function theCommandFails(PyStringNode $text): void
    {
        $this->says(Outcome::FAILURE, $text);
    }

    private function says(int $code, PyStringNode $text): void
    {
        Assert::notNull($this->outcome, 'The command did not run');
        $said = implode("\n", array_merge(...array_map(
            static fn (Message $message): array => $message->lines,
            $this->outcome->messages,
        )));
        Assert::same($said, $text->getRaw());
        Assert::same($this->outcome->code, $code);
    }

    private function path(): string
    {
        return $this->file ?? throw new LogicException('No file was made');
    }
}
