<?php

declare(strict_types=1);

namespace App\Infrastructure\Embedder;

use FFI;
use FFI\CData;
use FFI\Exception as FFIException;
use RuntimeException;

/**
 * The model's tokenizer (Hugging Face's, in Rust), called through FFI: daulet/tokenizers' C
 * library, built into the image as a shared library (Dockerfile, stage `tokenizers`). A text gives
 * its token ids with the model's special tokens; a text longer than the model takes is cut, its
 * end token kept. (PHPStan knows nothing of a C library's functions and fields: they are declared
 * in HEADER, so its "not found" is silenced on those lines.)
 */
final class Tokenizer
{
    /** The functions of daulet/tokenizers' C header (tokenizers.h) the embedder calls. */
    private const string HEADER = <<<'C'
        struct tokenizers_encode_options {
          bool add_special_tokens;
          bool return_type_ids;
          bool return_tokens;
          bool return_special_tokens_mask;
          bool return_attention_mask;
          bool return_offsets;
        };
        struct tokenizers_buffer {
          uint32_t *ids;
          uint32_t *type_ids;
          uint32_t *special_tokens_mask;
          uint32_t *attention_mask;
          char **tokens;
          size_t *offsets;
          size_t len;
        };
        void *tokenizers_from_file(const char *config, char **error);
        struct tokenizers_buffer tokenizers_encode(void *ptr, const char *message,
          const struct tokenizers_encode_options *options);
        void tokenizers_free_tokenizer(void *ptr);
        void tokenizers_free_buffer(struct tokenizers_buffer buffer);
        void tokenizers_free_string(char *string);
        C;

    private function __construct(private readonly FFI $ffi, private readonly CData $tokenizer)
    {
    }

    /**
     * The tokenizer read from its file (the model's tokenizer.json) with the C library.
     *
     * @throws RuntimeException the library or the file can't be read
     */
    public static function load(string $library, string $file): self
    {
        try {
            $ffi = FFI::cdef(self::HEADER, $library);
            $error = $ffi->new('char*');
            /** @var CData|null $tokenizer a pointer, or null when the file could not be read */
            $tokenizer = $ffi->tokenizers_from_file($file, FFI::addr($error)); // @phpstan-ignore method.notFound
        } catch (FFIException $e) {
            throw new RuntimeException(
                "The tokenizer library {$library} could not be loaded: {$e->getMessage()}",
                previous: $e,
            );
        }
        if ($tokenizer === null) {
            throw new RuntimeException("The tokenizer could not read {$file}");
        }

        return new self($ffi, $tokenizer);
    }

    /**
     * The text's token ids, with the start and end tokens, at most `$most`: a longer text is cut,
     * keeping its first tokens and the end token.
     *
     * @param int<2, max> $most
     * @return non-empty-list<int>
     */
    public function ids(string $text, int $most): array
    {
        $options = $this->ffi->new('struct tokenizers_encode_options');
        $options->add_special_tokens = true; // @phpstan-ignore property.notFound
        /** @var CData $buffer struct tokenizers_buffer */
        // @phpstan-ignore method.notFound
        $buffer = $this->ffi->tokenizers_encode($this->tokenizer, $text, FFI::addr($options));
        try {
            /** @var int $length */
            $length = $buffer->len; // @phpstan-ignore property.notFound
            /** @var CData $read uint32_t* */
            $read = $buffer->ids; // @phpstan-ignore property.notFound
            $ids = [];
            for ($i = 0; $i < $length; $i++) {
                /** @var int $id */
                $id = $read[$i];
                $ids[] = $id;
            }
        } finally {
            $this->ffi->tokenizers_free_buffer($buffer); // @phpstan-ignore method.notFound
        }
        if ($ids === []) {
            throw new RuntimeException('The tokenizer gave no tokens, not even its start and end');
        }

        return count($ids) > $most ? [...array_slice($ids, 0, $most - 1), $ids[count($ids) - 1]] : $ids;
    }

    public function __destruct()
    {
        $this->ffi->tokenizers_free_tokenizer($this->tokenizer); // @phpstan-ignore method.notFound
    }
}
