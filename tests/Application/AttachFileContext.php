<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AttachFile\AttachFile;
use App\Application\AttachFile\Data\FileToAttach;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Mind;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

/** The steps of AttachFile (features/attach_file.feature). */
final class AttachFileContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Named $named,
        private readonly MemoryStore $store,
    ) {
    }

    #[When('Claude attaches the file :name, :mediaType, :size bytes, as :fileId at :path to :title')]
    public function claudeAttaches(
        string $name,
        string $mediaType,
        int $size,
        string $fileId,
        string $path,
        string $title,
    ): void {
        ($this->run)(fn (): mixed => $this->pipelines->run(AttachFile::class, new FileToAttach(
            new By(Maker::Claude),
            $this->named->ref($title),
            $fileId,
            $path,
            $name,
            $mediaType,
            $size,
        )));
    }

    #[Then('the reference :address has the small copy :json')]
    public function theReferenceHasTheSmallCopy(string $address, string $json): void
    {
        $reference = $this->store->referenceAt($address, Mind::cases());
        Assert::notNull($reference);
        Assert::eq($reference->smallCopy, json_decode($json, true));
    }
}
