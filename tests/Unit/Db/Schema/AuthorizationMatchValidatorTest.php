<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AuthorizationMatchValidator directly: the supported `$` operators of a
 * conditional rule's match, list operands for $in and $nin (a dynamic token
 * excepted), and the $memberOf operand.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema\AuthorizationMatchValidator;
use OCA\OpenRegister\Exception\InvalidAuthorizationRuleException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Schema\AuthorizationMatchValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AuthorizationEntry::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AuthorizationMatchValidatorTest extends TestCase
{
    public function testSupportedOperatorsDynamicTokensAndNonOperatorKeysPass(): void
    {
        $this->expectNotToPerformAssertions();

        (new AuthorizationMatchValidator())->validate(
            [
                'status' => 'open',
                'owner'  => ['$eq' => '$userId', 'plain' => 'kept'],
                'team'   => ['$in' => '$userGroups'],
                'kind'   => ['$nin' => ['a', 'b']],
                'case'   => ['$memberOf' => ['schema' => 'case', 'property' => 'members', 'register' => 'r']],
                'list'   => [0 => 'x'],
            ],
            "action 'read' in schema"
        );
    }

    /**
     * @return array<string, array{0: array, 1: string}>
     */
    public static function invalidMatches(): array
    {
        return [
            'unsupported operator'      => [['s' => ['$regex' => 'x']], "uses the unsupported operator '\$regex'"],
            '$in with a scalar'         => [['s' => ['$in' => 'open']], "needs a list as the '\$in' operand"],
            '$nin with a map'           => [['s' => ['$nin' => ['k' => 'v']]], "needs a list as the '\$nin' operand"],
            '$memberOf as a list'       => [['s' => ['$memberOf' => ['case', 'members']]], "naming 'schema' and 'property'"],
            '$memberOf without property' => [['s' => ['$memberOf' => ['schema' => 'case']]], "naming 'schema' and 'property'"],
            '$memberOf blank schema'    => [['s' => ['$memberOf' => ['schema' => ' ', 'property' => 'm']]], "naming 'schema' and 'property'"],
        ];
    }

    #[DataProvider('invalidMatches')]
    public function testInvalidMatchIsRefusedWithItsLocation(array $match, string $message): void
    {
        try {
            (new AuthorizationMatchValidator())->validate($match, "action 'read' in schema");
            $this->fail('Expected a refusal');
        } catch (InvalidAuthorizationRuleException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            $this->assertStringContainsString("action 'read' in schema, property 's'", $e->getMessage());
        }
    }

    public function testUnsupportedOperatorMessageListsTheSupportedOnes(): void
    {
        $this->expectException(InvalidAuthorizationRuleException::class);
        $this->expectExceptionMessage('supported are $eq, $ne, $in');

        (new AuthorizationMatchValidator())->validate(['s' => ['$like' => 'x']], 'here');
    }
}
