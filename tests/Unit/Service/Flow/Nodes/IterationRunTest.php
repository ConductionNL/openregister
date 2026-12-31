<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * IterationRun directly: the source and body of an iteration step read from
 * its configuration, a single value read as a one-element list.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\Nodes\IterationRun;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use PHPUnit\Framework\TestCase;

class IterationRunTest extends TestCase
{
    /**
     * The loop's body steps are listed on the loop step itself, not traced from edges.
     *
     * @spec openspec/specs/flow-iteration/spec.md#scenario-membership-is-readable-without-tracing
     *
     * @return void
     */
    public function testSourceAndBodyComeFromTheStepConfig(): void
    {
        $step = new NodeInvocation(
            items: [],
            config: ['source' => ['{{item.lines}}'], 'body' => [['type' => 'openregister.set-fields']]],
            context: []
        );

        $run = new IterationRun($step, $this->createMock(FlowStepDispatcher::class));

        $this->assertSame(['{{item.lines}}'], $run->source());
        $this->assertSame([['type' => 'openregister.set-fields']], $run->body());
    }

    public function testAScalarSourceReadsAsAOneElementList(): void
    {
        $step = new NodeInvocation(items: [], config: ['source' => 'lines', 'body' => []], context: []);

        $run = new IterationRun($step, $this->createMock(FlowStepDispatcher::class));

        $this->assertSame(['lines'], $run->source());
        $this->assertSame([], $run->body());
    }
}
