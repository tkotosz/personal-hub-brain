<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use RuntimeException;

/**
 * The intake's classifiers, in order: the first that decides wins. When none does, the candidate
 * is held, with keep and forget as the choices.
 */
final readonly class Classifiers
{
    /** @param list<Classifier> $classifiers */
    public function __construct(private array $classifiers)
    {
    }

    /** @throws RuntimeException */
    public function decide(Candidate $candidate): Decision
    {
        foreach ($this->classifiers as $classifier) {
            $decision = $classifier->classify($candidate);
            if ($decision !== null) {
                return $decision;
            }
        }

        return self::choose('no filter rule applies');
    }

    /** A hold with keep (a new memory) and forget as the choices, the first being the suggestion. */
    public static function choose(string $because): Decision
    {
        return Decision::hold($because, [
            Decision::keep(['kept by choice']),
            Decision::forget(['forgotten by choice']),
        ]);
    }
}
