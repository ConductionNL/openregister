<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The checks an ensure call runs before it writes: existing rows must sit on
 * the same register and schema, every node's state must be reachable from
 * available in its type's lifecycle, and an existing item keeps its type.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\CasePlanEnsureChecks;
use OCA\OpenRegister\Service\Case\CasePlanTransitions;
use PHPUnit\Framework\TestCase;

class CasePlanEnsureChecksTest extends TestCase
{
    /**
     * A small lifecycle per type: a task goes available, active, completed
     * (and loops back from completed to active); a milestone only reaches
     * completed. Disabled is reachable from neither.
     */
    private const EDGES = [
        'humanTask' => ['available' => ['active'], 'active' => ['completed'], 'completed' => ['active']],
        'milestone' => ['available' => ['completed']],
    ];

    private function checks(): CasePlanEnsureChecks
    {
        $transitions = $this->createMock(CasePlanTransitions::class);
        $transitions->method('targetsFor')->willReturnCallback(
            static fn (string $type, string $from): array => (self::EDGES[$type][$from] ?? [])
        );

        return new CasePlanEnsureChecks($transitions);
    }

    public function testExistingRowsAreKeyedByItemKeyWhenTheirAnchorMatches(): void
    {
        $intake = CaseFixtures::row(id: 1, key: 'intake', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_ACTIVE);
        $done   = CaseFixtures::row(id: 2, key: 'done', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_AVAILABLE);
        $done->setSchemaId(null);

        $existing = $this->checks()->existing([$intake, $done], new CaseAnchor(objectUuid: 'o', registerId: 1, schemaId: 1));

        self::assertSame(['intake' => $intake, 'done' => $done], $existing, 'an unknown schema on the row is no mismatch');
        $unanchored = new CaseAnchor(objectUuid: 'o', registerId: null, schemaId: null);
        self::assertSame(['intake' => $intake], $this->checks()->existing([$intake], $unanchored));
    }

    public function testARowOnAnotherRegisterOrSchemaIsRefused(): void
    {
        $row = CaseFixtures::row(id: 1, key: 'intake', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_ACTIVE);

        try {
            $this->checks()->existing([$row], new CaseAnchor(objectUuid: 'o', registerId: 1, schemaId: 5));
            self::fail('a schema mismatch must be refused');
        } catch (CaseValidationException $e) {
            self::assertSame('The plan on this object is anchored to register 1 schema 1, not register 1 schema 5.', $e->getMessage());
        }

        $this->expectException(CaseValidationException::class);
        $this->checks()->existing([$row], new CaseAnchor(objectUuid: 'o', registerId: 3, schemaId: 1));
    }

    public function testStatesCollectEveryNodesTypeIncludingChildren(): void
    {
        $types = ['earlier' => 'stage'];
        $this->checks()->states(
            [
                ['key' => 'intake', 'type' => 'humanTask', 'state' => 'completed', 'children' => [
                    ['key' => 'check', 'type' => 'humanTask'],
                ]],
                ['key' => 'done', 'type' => 'milestone', 'state' => 'completed'],
                ['key' => 'later', 'type' => 'milestone'],
            ],
            $types
        );

        self::assertSame(
            ['earlier' => 'stage', 'intake' => 'humanTask', 'check' => 'humanTask', 'done' => 'milestone', 'later' => 'milestone'],
            $types,
            'a node without a state is available, which every lifecycle reaches'
        );
    }

    public function testAStateTheLifecycleCannotReachIsRefusedNamingWhatItCanReach(): void
    {
        $types = [];

        $this->expectException(CaseValidationException::class);
        $this->expectExceptionMessage("'done' (milestone) cannot carry state 'active'; its lifecycle reaches available, completed.");

        $this->checks()->states([['key' => 'done', 'type' => 'milestone', 'state' => 'active']], $types);
    }

    public function testAnUnreachableChildStateIsRefusedToo(): void
    {
        $types = [];

        $this->expectExceptionMessage("'check' (humanTask) cannot carry state 'disabled'; its lifecycle reaches available, active, completed.");

        $this->checks()->states(
            [['key' => 'intake', 'type' => 'humanTask', 'children' => [['key' => 'check', 'type' => 'humanTask', 'state' => 'disabled']]]],
            $types
        );
    }

    public function testAnExistingItemCannotBeEnsuredAsAnotherType(): void
    {
        $existing = ['intake' => CaseFixtures::row(id: 1, key: 'intake', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_ACTIVE)];

        $this->checks()->types(['intake' => 'humanTask', 'new' => 'milestone'], $existing);

        $this->expectException(CaseValidationException::class);
        $this->expectExceptionMessage("'intake' exists as a humanTask on this object; it cannot be ensured as a milestone.");
        $this->checks()->types(['intake' => 'milestone'], $existing);
    }
}
