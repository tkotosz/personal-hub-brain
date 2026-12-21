<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal\Data;

use App\Application\Shared\Data\By;

/**
 * Who answers which held proposal, with which of its choices (the index its choices carry). A held
 * mail answered keep or forget may also be remembered as a filter rule: by its `sender` (the
 * address) or its sender's `domain`, optionally only for subjects holding a text.
 */
final readonly class ProposalAnswer
{
    public function __construct(
        public By $by,
        public string $proposalId,
        public int $choice,
        public ?string $remember = null,
        public ?string $subject = null,
    ) {
    }
}
