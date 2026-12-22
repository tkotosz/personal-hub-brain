<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Kernel;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/** End to end, through the booted kernel: Claude saves a skill, only the admin app puts it in force. */
final class GuidanceTest extends TestCase
{
    public function testClaudeSavesAndOnlyTheAdminAppApproves(): void
    {
        $kernel = TestContainer::kernel();
        $saved = self::call($kernel, 'claude', 'mutation { saveBrainGuidance(input: {role: SKILL, name: "tea",'
            . ' appliesWhen: "making tea", text: "Warm the pot."}) { guidance { memoryId waits current { digest }'
            . ' inForce { text } } userErrors { code } } }');
        self::assertTrue(GraphQLCalls::dataAt($saved, 'saveBrainGuidance', 'guidance', 'waits'));
        self::assertNull(GraphQLCalls::dataAt($saved, 'saveBrainGuidance', 'guidance', 'inForce'));
        $input = [
            'memoryId' => GraphQLCalls::dataAt($saved, 'saveBrainGuidance', 'guidance', 'memoryId'),
            'digest' => GraphQLCalls::dataAt($saved, 'saveBrainGuidance', 'guidance', 'current', 'digest'),
        ];
        $approve = 'mutation($input: ApproveBrainGuidanceInput!) { approveBrainGuidance(input: $input) {'
            . ' guidance { inForce { text } } userErrors { code } } }';

        foreach (['claude', 'automations', 'someone', ''] as $client) {
            $refused = self::call($kernel, $client, $approve, ['input' => $input]);
            self::assertSame(
                'ONLY_THE_OWNER',
                GraphQLCalls::dataAt($refused, 'approveBrainGuidance', 'userErrors', '0', 'code'),
                "as \"{$client}\"",
            );
        }
        self::call($kernel, 'admin-app', $approve, ['input' => $input]);

        $skill = self::call($kernel, 'claude', '{ brainGuidance(role: SKILL, name: "tea") { inForce { text } } }');
        self::assertSame('Warm the pot.', GraphQLCalls::dataAt($skill, 'brainGuidance', '0', 'inForce', 'text'));
    }

    /** @param array<string, mixed> $variables */
    private static function call(Kernel $kernel, string $client, string $query, array $variables = []): mixed
    {
        return Responses::json($kernel->handle(Requests::json(
            '/graphql/admin',
            ['query' => $query, 'variables' => $variables],
        )->withHeader('x-hub-client', $client)));
    }
}
