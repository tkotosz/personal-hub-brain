<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ReviewPile\Data\HeldPage;
use App\Application\ReviewPile\Data\PageOfHeld;
use App\Application\ReviewPile\ReviewPile;
use App\Domain\Intake\HeldPosition;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\ProposalShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use GraphQL\Error\UserError;
use RuntimeException;
use Safe\Exceptions\UrlException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\base64_decode;

/** `Query.brainReviewPile(service, first, after)`: ReviewPile; the held proposals, oldest first, a page at a time. */
final readonly class BrainReviewPileQuery
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function __invoke(array $args): array
    {
        $first = $args['first'] ?? null;
        $after = Arguments::string($args, 'after');
        $position = $after === null ? null : self::position($after);
        if ($position instanceof InvalidValue) {
            throw new UserError(UserErrors::of($position)[0]['message']);
        }
        $page = $this->pipelines->run(
            ReviewPile::class,
            new PageOfHeld(Arguments::string($args, 'service'), is_int($first) ? $first : null, $position),
        );

        return match (true) {
            $page instanceof HeldPage => ProposalShapes::connection($page),
            $page instanceof InvalidValue => throw new UserError(UserErrors::of($page)[0]['message']),
            $page instanceof BrokenPipe => throw new RuntimeException(
                'The review pile could not be read',
                0,
                $page->exception,
            ),
        };
    }

    private static function position(string $cursor): HeldPosition|InvalidValue
    {
        try {
            return HeldPosition::from(base64_decode($cursor, true), 'after');
        } catch (UrlException) {
            return new InvalidValue('after', 'is not a position in the review pile');
        }
    }
}
