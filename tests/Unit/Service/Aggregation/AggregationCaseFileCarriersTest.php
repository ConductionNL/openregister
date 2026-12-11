<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for small carriers no test named, under Service/Aggregation,
 * Case/Nodes, File and Integration/Providers: each keeps what it is given,
 * and a share walk starts without a node.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Aggregation\MetricOperands;
use OCA\OpenRegister\Service\Aggregation\NativeOperatorTerm;
use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\Nodes\CaseStepCall;
use OCA\OpenRegister\Service\Case\Nodes\CaseStepRun;
use OCA\OpenRegister\Service\File\FileContentChange;
use OCA\OpenRegister\Service\Integration\Providers\ShareWalkRun;
use PHPUnit\Framework\TestCase;
use stdClass;

class AggregationCaseFileCarriersTest extends TestCase
{
    public function testAggregationOperandsAndTermsKeepTheirParts(): void
    {
        $operands = new MetricOperands(3.5, 0.0);
        self::assertSame([3.5, 0.0], [$operands->lhs, $operands->rhs]);

        $term = new NativeOperatorTerm('>=', 10);
        self::assertSame(['>=', 10], [$term->operator, $term->operand]);
        self::assertSame(['a', 'b'], (new NativeOperatorTerm('in', ['a', 'b']))->operand);
    }

    public function testACaseStepRunAndCallKeepTheirParts(): void
    {
        $run = new CaseStepRun([['json' => ['uuid' => 'o-1']]], ['uuid' => ''], ['runAs' => 'alice']);
        self::assertSame([['json' => ['uuid' => 'o-1']]], $run->items);
        self::assertSame(['uuid' => ''], $run->config);
        self::assertSame(['runAs' => 'alice'], $run->context);

        $anchor = new CaseAnchor('o-1', 2, 7);
        $call   = new CaseStepCall($anchor, 'alice');
        self::assertSame($anchor, $call->target);
        self::assertSame('alice', $call->uid);
    }

    public function testAFileContentChangeKeepsContentAndTags(): void
    {
        $change = new FileContentChange('hello', ['concept']);
        self::assertSame('hello', $change->content);
        self::assertSame(['concept'], $change->tags);
        self::assertNull((new FileContentChange(null, []))->content);
    }

    public function testAShareWalkStartsWithoutANode(): void
    {
        $manager = new stdClass();
        $walk    = new ShareWalkRun($manager, 'alice');
        self::assertSame($manager, $walk->shareManager);
        self::assertSame('alice', $walk->userId);
        self::assertNull($walk->node);
    }
}
