<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AuthorizationRulesValidator directly: which actions a schema's (or a
 * property's) authorization block may name, the shape of a group rule and a
 * conditional rule, the supported match operators, list operands for $in and
 * $nin, the $memberOf operand and the crossOrganisation marker.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema\AuthorizationRulesValidator;
use OCA\OpenRegister\Exception\InvalidAuthorizationRuleException;
use OCA\OpenRegister\Service\Rbac\AppDeclaredVerbs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AuthorizationRulesValidatorTest extends TestCase
{
    protected function tearDown(): void
    {
        (new AppDeclaredVerbs())->useSource(null);
    }

    public function testEmptyBlocksAreValid(): void
    {
        $validator = new AuthorizationRulesValidator([]);

        $this->assertTrue($validator->validate(null, null));
        $this->assertTrue($validator->validate([], ['title' => ['type' => 'string']]));
    }

    public function testCanonicalDeclaredAndAppVerbsAreAccepted(): void
    {
        (new AppDeclaredVerbs())->useSource(static fn (): array => ['approve']);
        $validator = new AuthorizationRulesValidator(['publish']);

        $this->assertTrue(
            $validator->validate(
                [
                    'read'              => ['public', 'vth'],
                    'update'            => [['group' => 'vth', 'match' => ['status' => ['$in' => ['open', 'nieuw']]]]],
                    'publish'           => ['redactie'],
                    'approve'           => ['managers'],
                    'inheritFromPublic' => true,
                ],
                null
            )
        );
    }

    public function testMatchOperatorsAndOperandsThatPass(): void
    {
        $rule = [
            'group'             => 'vth',
            'crossOrganisation' => false,
            'match'             => [
                'status'    => ['$nin' => ['dicht']],
                'owner'     => ['$eq' => '$userId'],
                'team'      => ['$in' => '$userGroups'],
                'case'      => ['$memberOf' => ['schema' => 'case', 'property' => 'members']],
                'plain'     => 'value',
                'nonOp'     => ['notAnOperator' => 1, 0 => 'x'],
                'amount'    => ['$gte' => 10, '$lt' => 100],
            ],
        ];

        $this->assertTrue((new AuthorizationRulesValidator([]))->validate(['read' => [$rule]], null));
    }

    public function testPropertyBlocksAreValidatedWithTheirOwnContext(): void
    {
        $this->expectException(InvalidAuthorizationRuleException::class);
        $this->expectExceptionMessage("Invalid authorization action 'peek' in property 'bsn'");

        (new AuthorizationRulesValidator([]))->validate(null, ['title' => 'not an array', 'bsn' => ['authorization' => ['peek' => ['x']]]]);
    }

    /**
     * @return array<string, array{array<string, mixed>|null, array<string, mixed>|null, string}>
     */
    public static function refused(): array
    {
        return [
            'unknown action'                 => [['peek' => ['x']], null, "Invalid authorization action 'peek' in schema"],
            'rules not a list'               => [['read' => 'vth'], null, 'must be an array'],
            'blank group'                    => [['read' => ['  ']], null, 'must be a non-empty string'],
            'rule of the wrong type'         => [['read' => [42]], null, 'must be a string or conditional object'],
            'conditional without group'      => [['read' => [['match' => []]]], null, "must have a 'group' key"],
            'conditional with blank group'   => [['read' => [['group' => '']]], null, "'group' for"],
            'conditional group not a string' => [['read' => [['group' => ['a']]]], null, "'group' for"],
            'match not an array'             => [['read' => [['group' => 'a', 'match' => 'x']]], null, "'match' for"],
            'unsupported operator'           => [
                ['read' => [['group' => 'a', 'match' => ['s' => ['$regex' => 'x']]]]],
                null,
                "unsupported operator '\$regex'",
            ],
            '$in with a scalar'              => [
                ['read' => [['group' => 'a', 'match' => ['s' => ['$in' => 'open']]]]],
                null,
                "list as the '\$in' operand",
            ],
            '$nin with a map'                => [
                ['read' => [['group' => 'a', 'match' => ['s' => ['$nin' => ['k' => 'v']]]]]],
                null,
                "list as the '\$nin' operand",
            ],
            '$memberOf as a list'            => [
                ['read' => [['group' => 'a', 'match' => ['s' => ['$memberOf' => ['case', 'members']]]]]],
                null,
                "'\$memberOf' operand",
            ],
            '$memberOf without property'     => [
                ['read' => [['group' => 'a', 'match' => ['s' => ['$memberOf' => ['schema' => 'case', 'property' => ' ']]]]]],
                null,
                "'\$memberOf' operand",
            ],
            'crossOrganisation not boolean'  => [['read' => [['group' => 'a', 'crossOrganisation' => 'yes']]], null, "'crossOrganisation'"],
            'property block not an array'    => [null, ['bsn' => ['authorization' => 'vth']], "property 'bsn' must be an array"],
        ];
    }

    /**
     * @param array<string, mixed>|null $authorization The schema's authorization block.
     * @param array<string, mixed>|null $properties    The schema's properties.
     * @param string                    $message       Part of the expected refusal.
     *
     * @return void
     */
    #[DataProvider('refused')]
    public function testRefusals(?array $authorization, ?array $properties, string $message): void
    {
        $this->expectException(InvalidAuthorizationRuleException::class);
        $this->expectExceptionMessage($message);

        (new AuthorizationRulesValidator([]))->validate($authorization, $properties);
    }

    public function testRefusalNamesTheValidActions(): void
    {
        try {
            (new AuthorizationRulesValidator(['publish']))->validate(['peek' => []], null);
            $this->fail('peek was accepted');
        } catch (InvalidAuthorizationRuleException $refusal) {
            $this->assertStringContainsString('read', $refusal->getMessage());
            $this->assertStringContainsString('publish', $refusal->getMessage());
        }
    }
}
