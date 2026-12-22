<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use FFI;
use InvalidArgumentException;
use JsonException;
use LogicException;
use PDO;
use PDOException;
use PDOStatement;
use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Throwable;
use Transliterator;
use Turnout\Pipeline\DomainError;

/**
 * The layers keep to themselves, checked by PHPStan (phpat; registered in phpstan.dist.neon).
 * The domain, the application and the adapters may use only what is listed for them: a package
 * or a class of PHP's that isn't listed fails, on purpose (add it here when a layer needs it).
 * The ways in (HTTP, the console, events) don't use each other, except the console's worker,
 * which runs the events' way in.
 */
final class Layers
{
    public function testTheDomainUsesOnlyItself(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Domain'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('Tkotosz\NoThrow'),
                Selector::classname(RuntimeException::class),
                Selector::classname(LogicException::class),
                // the enums' own interface (Kind::tryFrom())
                Selector::classname(BackedEnum::class),
                // moments read and written (Moment), shapes read from GeoJSON (Shape)
                Selector::classname(DateTimeImmutable::class),
                Selector::classname(DateTimeZone::class),
                Selector::classname(Exception::class),
                Selector::classname(JsonException::class),
                // words folded to lower case without accents (Words)
                Selector::classname(Transliterator::class),
                Selector::inNamespace('Safe'),
                // a value that can't be made (InvalidText) is a domain error, as the pipeline knows them
                Selector::classname(DomainError::class),
            )
            ->because('the domain is what the other layers build on');
    }

    public function testTheApplicationUsesOnlyTheDomainAndThePipeline(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Application'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('App\Application'),
                Selector::inNamespace('Turnout\Pipeline'),
                Selector::inNamespace('Tkotosz\NoThrow'),
                Selector::classname(RuntimeException::class),
                // a handler of the intake that can't carry out its decision is caught, the candidate failing (Intake)
                Selector::classname(Throwable::class),
                // an outcome that has no handler (Handlers)
                Selector::classname(LogicException::class),
                Selector::classname(DateTimeImmutable::class),
                // the enums' own interface (SearchBranch::from())
                Selector::classname(BackedEnum::class),
                // the time, from the clock the container gives
                Selector::classname(ClockInterface::class),
            )
            ->because('a use case takes a command and gives a domain result; it knows no way in, no adapter');
    }

    public function testTheAdaptersUseOnlyTheDomain(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Infrastructure'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Domain'),
                Selector::inNamespace('App\Infrastructure'),
                // the read models they implement: a use case's ReadModel namespace
                Selector::classname('/^App\\\\Application\\\\[^\\\\]+\\\\ReadModel\\\\/', true),
                // the database, the events it records with a change, the request's correlation id
                Selector::classname(PDO::class),
                Selector::classname(PDOException::class),
                Selector::classname(PDOStatement::class),
                Selector::classname(JsonException::class),
                // the time new ids are made at (PostgresMemoryStore::nextId)
                Selector::classname(ClockInterface::class),
                Selector::inNamespace('Tkotosz\CloudEventsOutbox'),
                Selector::inNamespace('PersonalHub\Sdk\Correlation'),
                Selector::inNamespace('Safe'),
                Selector::classname(RuntimeException::class),
                Selector::classname(InvalidArgumentException::class),
                Selector::classname(Throwable::class),
                Selector::classname(DateTimeImmutable::class),
                Selector::classname(DateTimeZone::class),
                // the embedder: the model's tokenizer (a C library) through FFI, ONNX Runtime
                // through ankane/onnxruntime, the embedder service asked over HTTP
                Selector::classname(FFI::class),
                Selector::classname(FFI\CData::class),
                Selector::classname(FFI\Exception::class),
                Selector::inNamespace('OnnxRuntime'),
                Selector::inNamespace('Symfony\Contracts\HttpClient'),
            )
            ->because('an adapter implements a domain interface or a read model; the container picks it');
    }

    public function testTheHttpWayInKnowsNothingOfTheOthers(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Http'))
            ->shouldNot()
            ->dependOn()
            ->classes(
                Selector::inNamespace('Symfony\Component\Console'),
                Selector::inNamespace('Turnout\Console'),
                Selector::inNamespace('App\Presentation\Cli'),
                Selector::inNamespace('App\Presentation\Events'),
            )
            ->because('each way in stands on its own');
    }

    public function testTheEventsWayInKnowsNothingOfTheOthers(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Events'))
            ->shouldNot()
            ->dependOn()
            ->classes(
                Selector::inNamespace('Psr\Http'),
                Selector::inNamespace('Turnout\Http'),
                Selector::inNamespace('Turnout\Console'),
                Selector::inNamespace('App\Presentation\Http'),
                Selector::inNamespace('App\Presentation\Cli'),
            )
            ->because('each way in stands on its own');
    }

    public function testTheConsoleWayInKnowsNothingOfHttp(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Presentation\Cli'))
            ->shouldNot()
            ->dependOn()
            ->classes(
                Selector::inNamespace('Psr\Http'),
                Selector::inNamespace('Turnout\Http'),
                Selector::inNamespace('App\Presentation\Http'),
            )
            ->because('each way in stands on its own');
    }
}
