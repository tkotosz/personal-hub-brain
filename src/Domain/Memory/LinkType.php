<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** The types of link, listed here. */
enum LinkType: string
{
    /** connected, without saying how */
    case Related = 'related';
    /** a part of the other (a ride part of a trip) */
    case PartOf = 'part_of';
    /** outdated: the other is its next version */
    case ReplacedBy = 'replaced_by';
    /** came from the other (a photo from a Takeout archive) */
    case CameFrom = 'came_from';
    /** is about the other (a note about a topic) */
    case About = 'about';
    /** merged into the other: this one is deleted, the other holds all it had (only a merge makes it) */
    case MergedInto = 'merged_into';
    /** made with the other: a contract with its provider */
    case With = 'with';

    /** Whether the link says the same both ways round (related): then two memories have it once, not once each way. */
    public function isMutual(): bool
    {
        return $this === self::Related;
    }

    /** Whether only a merge makes and removes it (merged_into), never a link by hand. */
    public function isMadeByMerging(): bool
    {
        return $this === self::MergedInto;
    }
}
