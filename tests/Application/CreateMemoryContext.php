<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Json;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Moment;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/** The steps of CreateMemory (features/create_memory.feature). */
final class CreateMemoryContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly Kept $kept,
    ) {
    }

    #[When('the owner makes a :kind called :title')]
    public function theOwnerMakes(string $kind, string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            CreateMemory::class,
            new NewMemory(new By(Maker::Owner), 'owner', $kind, $title, 'the owner said so'),
        ));
    }

    #[When('the owner makes a :sport activity called :title with the property :name of :value')]
    public function theOwnerMakesAnActivity(string $sport, string $title, string $name, int $value): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            CreateMemory::class,
            new NewMemory(
                new By(Maker::Owner),
                'owner',
                'activity',
                $title,
                'the owner said so',
                properties: ['sport' => $sport, $name => $value],
            ),
        ));
    }

    #[When('the owner makes a person called :title with the birthday :birthday')]
    public function theOwnerMakesAPerson(string $title, string $birthday): void
    {
        $this->makePerson($title, ['birthday' => $birthday]);
    }

    #[When('the owner makes a person called :title with the birthday :birthday and the birth year :year')]
    public function theOwnerMakesAPersonBornIn(string $title, string $birthday, int $year): void
    {
        $this->makePerson($title, ['birthday' => $birthday, 'birth_year' => $year]);
    }

    #[When('the owner makes a person called :title with the birth year :year written as text')]
    public function theOwnerMakesAPersonWithTheYearAsText(string $title, string $year): void
    {
        $this->makePerson($title, ['birth_year' => $year]);
    }

    #[When('the owner makes a contract called :title with the number :number')]
    public function theOwnerMakesAContract(string $title, string $number): void
    {
        $this->make('contract', $title, ['number' => $number]);
    }

    #[When('the owner makes a contract called :title with the number :number written as a number')]
    public function theOwnerMakesAContractWithANumber(string $title, int $number): void
    {
        $this->make('contract', $title, ['number' => $number]);
    }

    #[When('the owner makes a coupon called :title with the properties:')]
    public function theOwnerMakesACoupon(string $title, PyStringNode $json): void
    {
        $decoded = json_decode($json->getRaw(), true);
        Assert::isMap($decoded);
        $this->make('coupon', $title, $decoded);
    }

    #[Then(':title has the properties :json')]
    public function hasTheProperties(string $title, string $json): void
    {
        Assert::same(
            Json::canonical($this->kept->memory($title)->properties),
            Json::canonical(json_decode($json, true)),
        );
    }

    #[When('the owner makes a :kind called :title without saying where it came from')]
    public function theOwnerMakesWithoutOrigin(string $kind, string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            CreateMemory::class,
            new NewMemory(new By(Maker::Owner), 'owner', $kind, $title, ''),
        ));
    }

    #[When('Claude makes a :kind called :title in its own mind')]
    public function claudeMakes(string $kind, string $title): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Claude),
            'claude',
            $kind,
            $title,
            'Claude learned it',
        )));
    }

    #[When('the owner makes a :kind called :title that happened in :place')]
    public function theOwnerMakesInAPlace(string $kind, string $title, string $place): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Owner),
            'owner',
            $kind,
            $title,
            'experienced it',
            happenedIn: $this->named->ref($place),
        )));
    }

    #[When('the owner makes a :kind called :title that happened from :from to :to')]
    public function theOwnerMakesOverASpan(string $kind, string $title, string $from, string $to): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(CreateMemory::class, new NewMemory(
            new By(Maker::Owner),
            'owner',
            $kind,
            $title,
            'experienced it',
            happenedFrom: $from,
            happenedTo: $to,
        )));
    }

    #[Then(':title happened in :place')]
    public function happenedIn(string $title, string $place): void
    {
        Assert::eq($this->kept->memory($title)->happenedIn, $this->named->memory($place));
    }

    #[Then(':title happened from :from to :to')]
    public function happenedFromTo(string $title, string $from, string $to): void
    {
        $span = $this->kept->memory($title)->happenedAt;
        Assert::notNull($span);
        Assert::same(Moment::write($span->from), Moment::write(new DateTimeImmutable($from)));
        Assert::same(Moment::write($span->to), Moment::write(new DateTimeImmutable($to)));
    }

    /** @param array<string, mixed> $properties */
    private function makePerson(string $title, array $properties): void
    {
        $this->make('person', $title, $properties);
    }

    /** @param array<string, mixed> $properties */
    private function make(string $kind, string $title, array $properties): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            CreateMemory::class,
            new NewMemory(new By(Maker::Owner), 'owner', $kind, $title, 'the owner said so', properties: $properties),
        ));
    }
}
