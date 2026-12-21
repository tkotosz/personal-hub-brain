<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Embedder;

use App\Domain\Meaning\TextRole;
use App\Infrastructure\Embedder\E5Model;
use App\Infrastructure\Embedder\Tokenizer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The real model, as the embedder runs it: the image's libraries and the model's files in
 * var/model. Skipped without them, so `make test` (the dev image has the libraries, not the model)
 * downloads nothing: `docker/embedder/fetch-model var/model` puts the files there, and the tests
 * run in the production image or in a dev container with that folder mounted.
 */
final class E5ModelTest extends TestCase
{
    private const string FOLDER = __DIR__ . '/../../../../var/model';
    private const string ONNX_RUNTIME = '/usr/lib/libonnxruntime.so.1';
    private const string TOKENIZERS = '/usr/local/lib/libtokenizers.so';

    private static ?E5Model $model = null;

    public function testItsVectorsAre768DimensionsOfUnitLengthNamedByTheModelVersion(): void
    {
        $embedding = self::model()->embed(TextRole::Passage, 'Esti kerékpározás');

        self::assertSame(E5Model::VERSION, $embedding->model);
        self::assertSame(768, $embedding->vector->dimensions());
        self::assertEqualsWithDelta(1.0, array_sum(array_map(
            static fn (float $value): float => $value * $value,
            $embedding->vector->values,
        )), 1e-9);
    }

    public function testTextsOfTheSameMeaningAreNearerThanTextsOfAnother(): void
    {
        $question = self::model()->embed(TextRole::Question, 'bike ride in the evening');
        $hungarian = self::model()->embed(TextRole::Passage, 'Esti kerékpározás a Duna mentén');
        $english = self::model()->embed(TextRole::Passage, 'An evening cycling trip along the river');
        $other = self::model()->embed(TextRole::Passage, 'A lakás közös költségének számlája');

        $unrelated = $question->vector->distanceTo($other->vector);
        self::assertLessThan($unrelated, $question->vector->distanceTo($hungarian->vector));
        self::assertLessThan($unrelated, $question->vector->distanceTo($english->vector));
    }

    public function testAQuestionAndAPassageOfTheSameTextDifferAndEachIsRepeatable(): void
    {
        $question = self::model()->embed(TextRole::Question, 'Esti kerékpározás');
        $passage = self::model()->embed(TextRole::Passage, 'Esti kerékpározás');
        $again = self::model()->embed(TextRole::Question, 'Esti kerékpározás');

        self::assertGreaterThan(0.001, $question->vector->distanceTo($passage->vector));
        self::assertTrue($question->vector->equals($again->vector));
    }

    public function testALongTextIsCutAtTheModelsLimit(): void
    {
        $long = self::model()->embed(TextRole::Passage, str_repeat('kerékpár ', 600));
        $longer = self::model()->embed(TextRole::Passage, str_repeat('kerékpár ', 900) . 'zongora');

        self::assertTrue($long->vector->equals($longer->vector));
    }

    public function testTheTokensStartAndEndWithTheModelsOwnAndAreCut(): void
    {
        self::model();
        $tokenizer = Tokenizer::load(self::TOKENIZERS, self::FOLDER . '/' . E5Model::TOKENIZER_FILE);

        $ids = $tokenizer->ids('passage: Esti kerékpározás', 512);
        self::assertSame(0, $ids[0]);
        self::assertSame(2, $ids[count($ids) - 1]);
        self::assertGreaterThan(4, count($ids));

        $cut = $tokenizer->ids(str_repeat('kerékpár ', 600), 512);
        self::assertCount(512, $cut);
        self::assertSame(0, $cut[0]);
        self::assertSame(2, $cut[511]);
        $whole = $tokenizer->ids(str_repeat('kerékpár ', 600), 1000);
        self::assertSame(array_slice($whole, 0, 511), array_slice($cut, 0, 511));
        self::assertCount(5, $tokenizer->ids(str_repeat('kerékpár ', 600), 5));
    }

    public function testFilesItCantReadAreSaid(): void
    {
        self::model();
        $model = new E5Model('/nowhere', self::ONNX_RUNTIME, self::TOKENIZERS, 2);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('The tokenizer could not read /nowhere/tokenizer.json');

        $model->embed(TextRole::Question, 'a');
    }

    private static function model(): E5Model
    {
        if (!is_file(self::FOLDER . '/' . E5Model::MODEL_FILE) || !is_file(self::TOKENIZERS)) {
            self::markTestSkipped('No model here: docker/embedder/fetch-model var/model puts it in var/model');
        }

        return self::$model ??= new E5Model(self::FOLDER, self::ONNX_RUNTIME, self::TOKENIZERS, 2);
    }
}
