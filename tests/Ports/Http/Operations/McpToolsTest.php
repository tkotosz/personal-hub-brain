<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\Operations;

use GraphQL\Language\AST\DirectiveNode;
use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\FieldNode;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\AST\NodeList;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Language\Parser;
use GraphQL\Language\Visitor;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use PHPUnit\Framework\TestCase;
use Tkotosz\GraphQLFederation\Subgraph;

use function Safe\file_get_contents;

/**
 * The tool file `mcp-tools/admin.graphql` (personal-hub contract/mcp-tools.md): named operations
 * only, one `@mcpTool` each with a `brain_` name and a description, each valid against the
 * service's own schema, and every query and mutation field of the schema used by a tool, except those only
 * the owner may use.
 */
final class McpToolsTest extends TestCase
{
    /** What is in force for Claude is the owner's to decide, in the admin app: never a tool. */
    private const array ONLY_THE_OWNERS = ['approveBrainGuidance', 'removeBrainGuidance'];

    public function testTheFileParsesAndHoldsOnlyNamedOperations(): void
    {
        $document = self::document();

        self::assertSame([], self::fragments($document), 'The tool file holds fragments: write them inline.');
        foreach (self::operations($document) as $operation) {
            self::assertNotNull($operation->name, 'An operation without a name: every tool is a named operation.');
        }
    }

    public function testEachOperationHasOneToolWithAUniqueBrainName(): void
    {
        $problems = [];
        $names = [];
        foreach (self::operations(self::document()) as $operation) {
            $operationName = self::nameOf($operation);
            $tools = self::toolDirectives($operation);
            if (count($tools) !== 1) {
                $problems[] = "{$operationName}: needs exactly one @mcpTool, has " . count($tools);
                continue;
            }
            $name = self::argument($tools[0], 'name') ?? '';
            $description = self::argument($tools[0], 'description') ?? '';
            if (!str_starts_with($name, 'brain_')) {
                $problems[] = "{$operationName}: the tool name \"{$name}\" does not start with brain_";
            }
            if (trim($description) === '') {
                $problems[] = "{$operationName}: the tool has no description";
            }
            $names[] = $name;
        }

        $duplicates = array_keys(array_filter(array_count_values($names), static fn (int $n): bool => $n > 1));
        foreach ($duplicates as $duplicate) {
            $problems[] = "the tool name \"{$duplicate}\" is used more than once";
        }
        self::assertSame([], $problems);
    }

    public function testEveryOperationValidatesAgainstTheServiceSchema(): void
    {
        $schema = self::schema();
        $problems = [];
        foreach (self::operations(self::document()) as $operation) {
            // the @mcpTool directive is the platform's, not GraphQL's: removed before validating
            $stripped = Visitor::visit(
                new DocumentNode(['definitions' => new NodeList([$operation])]),
                [NodeKind::DIRECTIVE => ['enter' => static fn (): mixed => Visitor::removeNode()]],
            );
            self::assertInstanceOf(DocumentNode::class, $stripped);
            foreach (DocumentValidator::validate($schema, $stripped) as $error) {
                $problems[] = self::nameOf($operation) . ': ' . $error->getMessage();
            }
        }
        self::assertSame([], $problems);
    }

    public function testEveryQueryAndMutationFieldOfTheSchemaHasATool(): void
    {
        $used = [];
        foreach (self::operations(self::document()) as $operation) {
            foreach (self::rootFields($operation) as $field) {
                $used[$field] = true;
            }
        }

        $schema = self::schema();
        $fields = [];
        foreach ([$schema->getQueryType(), $schema->getMutationType()] as $root) {
            if ($root === null) {
                continue;
            }
            foreach (array_keys($root->getFields()) as $field) {
                if (!str_starts_with($field, '_')) {
                    $fields[] = $field;
                }
            }
        }

        self::assertSame(
            [],
            array_values(array_diff($fields, array_keys($used), self::ONLY_THE_OWNERS)),
            'These query or mutation fields have no tool in mcp-tools/admin.graphql.',
        );
        self::assertSame(
            [],
            array_values(array_intersect(self::ONLY_THE_OWNERS, array_keys($used))),
            'These mutation fields must have no tool: only the owner uses them.',
        );
    }

    private static function document(): DocumentNode
    {
        return Parser::parse(file_get_contents(dirname(__DIR__, 4) . '/mcp-tools/admin.graphql'));
    }

    private static function schema(): Schema
    {
        return new Subgraph(sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'))->schema();
    }

    private static function nameOf(OperationDefinitionNode $operation): string
    {
        return $operation->name === null ? '(unnamed)' : $operation->name->value;
    }

    /** @return list<OperationDefinitionNode> */
    private static function operations(DocumentNode $document): array
    {
        $operations = [];
        foreach ($document->definitions as $definition) {
            if ($definition instanceof OperationDefinitionNode) {
                $operations[] = $definition;
            }
        }

        return $operations;
    }

    /** @return list<FragmentDefinitionNode> */
    private static function fragments(DocumentNode $document): array
    {
        $fragments = [];
        foreach ($document->definitions as $definition) {
            if ($definition instanceof FragmentDefinitionNode) {
                $fragments[] = $definition;
            }
        }

        return $fragments;
    }

    /** @return list<DirectiveNode> */
    private static function toolDirectives(OperationDefinitionNode $operation): array
    {
        $tools = [];
        foreach ($operation->directives as $directive) {
            if ($directive->name->value === 'mcpTool') {
                $tools[] = $directive;
            }
        }

        return $tools;
    }

    private static function argument(DirectiveNode $directive, string $name): ?string
    {
        foreach ($directive->arguments as $argument) {
            if ($argument->name->value === $name && $argument->value instanceof StringValueNode) {
                return $argument->value->value;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function rootFields(OperationDefinitionNode $operation): array
    {
        $fields = [];
        foreach ($operation->selectionSet->selections as $selection) {
            if ($selection instanceof FieldNode) {
                $fields[] = $selection->name->value;
            }
        }

        return $fields;
    }
}
