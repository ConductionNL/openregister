<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ChainPosition::order directly: the snapshot's own order wins, cast to an
 * integer; without one the position in the chain is the order.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Task\ChainPosition;
use PHPUnit\Framework\TestCase;

class ChainPositionTest extends TestCase
{
    public function testSnapshotOrderWinsOverTheIndex(): void
    {
        $this->assertSame(5, (new ChainPosition(snapshot: ['order' => 5], index: 1, count: 3))->order());
        $this->assertSame(7, (new ChainPosition(snapshot: ['order' => '7'], index: 1, count: 3))->order());
        $this->assertSame(0, (new ChainPosition(snapshot: ['order' => 0], index: 2, count: 3))->order());
    }

    public function testIndexIsTheOrderWithoutOne(): void
    {
        $this->assertSame(2, (new ChainPosition(snapshot: ['title' => 'Controle'], index: 2, count: 3))->order());
        $this->assertSame(1, (new ChainPosition(snapshot: ['order' => null], index: 1, count: 3))->order());
    }
}
