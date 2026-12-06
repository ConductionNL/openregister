<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CasePlanValidation directly (sentry checks stubbed): a plan needs items,
 * keys are well-formed and unique across every level, settings lists are
 * checked, repetition needs max >= 1, and the flows that items bind are
 * collected into settings.flows.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\CasePlanValidation;
use OCA\OpenRegister\Service\Case\CaseSentryEvaluator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CasePlanValidationTest extends TestCase
{
    private function validation(): CasePlanValidation
    {
        return new CasePlanValidation($this->createMock(CaseSentryEvaluator::class));
    }

    public function testNormalisesAPlanAndCollectsBoundFlows(): void
    {
        $result = $this->validation()->definition(
            [
                'settings' => ['results' => ['verleend', 'geweigerd'], 'authorization' => ['vth', 'user:ines']],
                'items'    => [
                    ['key' => 'intake', 'type' => 'stage', 'children' => [['key' => 'check', 'type' => 'humanTask']]],
                    ['key' => 'besluit', 'type' => 'stage', 'flow' => 'flow-besluit'],
                    ['key' => ' run.1 ', 'type' => 'processTask', 'flow' => ' flow-run '],
                    ['key' => 'klaar', 'type' => 'milestone'],
                ],
            ]
        );

        $this->assertSame(['besluit' => 'flow-besluit', 'run.1' => 'flow-run'], $result['settings']['flows']);
        $this->assertSame(['verleend', 'geweigerd'], $result['settings']['results']);
        $this->assertSame('run.1', $result['items'][2]['key']);
        $this->assertSame([], $result['items'][1]['children']);
        $this->assertSame('check', $result['items'][0]['children'][0]['key']);
        $this->assertSame([], $result['items'][0]['children'][0]['children']);
    }

    public function testNoFlowsMeansNoFlowsSetting(): void
    {
        $result = $this->validation()->definition(['items' => [['key' => 'a', 'type' => 'humanTask']]]);

        $this->assertSame([], $result['settings']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refused(): array
    {
        $task = ['key' => 'a', 'type' => 'humanTask'];

        return [
            'no items'                   => [[], 'non-empty `items`'],
            'empty items'                => [['items' => []], 'non-empty `items`'],
            'settings not an object'     => [['settings' => 'x', 'items' => [$task]], '`settings` must be an object'],
            'results not a string list'  => [['settings' => ['results' => ['ok', '']], 'items' => [$task]], '`settings.results`'],
            'writeThrough not an object' => [['settings' => ['writeThrough' => 'x'], 'items' => [$task]], '`settings.writeThrough`'],
            'authorization not a list'   => [['settings' => ['authorization' => 'vth'], 'items' => [$task]], 'settings.authorization must be'],
            'item not an object'         => [['items' => ['a']], 'items[0] must be an object'],
            'missing key'                => [['items' => [['type' => 'humanTask']]], 'items[0] needs a `key`'],
            'key with a space'           => [['items' => [['key' => 'a b', 'type' => 'humanTask']]], 'needs a `key`'],
            'key starting with a dot'    => [['items' => [['key' => '.a', 'type' => 'humanTask']]], 'needs a `key`'],
            'key too long'               => [['items' => [['key' => str_repeat('a', 129), 'type' => 'humanTask']]], 'needs a `key`'],
            'duplicate key across levels' => [
                ['items' => [['key' => 's', 'type' => 'stage', 'children' => [$task]], $task]],
                "items[1] repeats item key 'a'",
            ],
            'item authorization'         => [['items' => [$task + ['authorization' => [1]]]], "'a'.authorization must be"],
            'repetition max 0'           => [['items' => [$task + ['repetition' => ['max' => 0]]]], "'a'.repetition must be"],
            'repetition not an object'   => [['items' => [$task + ['repetition' => 2]]], "'a'.repetition must be"],
            'child path in the message'  => [
                ['items' => [['key' => 's', 'type' => 'stage', 'children' => [['key' => 'c', 'type' => 'nope']]]]],
                'items[0].children[0]',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $definition The plan definition.
     * @param string               $message    Part of the expected refusal.
     *
     * @return void
     */
    #[DataProvider('refused')]
    public function testRefusals(array $definition, string $message): void
    {
        $this->expectException(CaseValidationException::class);
        $this->expectExceptionMessage($message);

        $this->validation()->definition($definition);
    }

    public function testKeyOf128CharactersAndRepetitionOfOneAreAccepted(): void
    {
        $key    = str_repeat('k', 128);
        $result = $this->validation()->definition(['items' => [['key' => $key, 'type' => 'humanTask', 'repetition' => ['max' => 1]]]]);

        $this->assertSame($key, $result['items'][0]['key']);
    }

    public function testEveryNodesCriteriaGoToTheSentryChecks(): void
    {
        $sentries = $this->createMock(CaseSentryEvaluator::class);
        $sentries->expects($this->exactly(4))->method('validateCriteria')->willReturnCallback(
            function (mixed $criteria, string $where): void {
                $this->assertContains($where, ["'a' entry", "'a' exit", "'b' entry", "'b' exit"]);
            }
        );

        (new CasePlanValidation($sentries))->definition(
            ['items' => [['key' => 'a', 'type' => 'humanTask', 'entryCriteria' => []], ['key' => 'b', 'type' => 'milestone']]]
        );
    }
}
