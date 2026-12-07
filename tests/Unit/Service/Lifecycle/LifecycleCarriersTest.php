<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/Lifecycle carriers no test named: a
 * submission keeps its action and data, a command names the object it
 * moves, and a graph block keeps the block and the field it reads.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphBlock;
use OCA\OpenRegister\Service\Lifecycle\TransitionCommand;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubmission;
use PHPUnit\Framework\TestCase;

class LifecycleCarriersTest extends TestCase
{
    public function testACommandNamesTheObjectAndKeepsTheSubmission(): void
    {
        $submission = new TransitionSubmission('close', ['reason' => 'done']);
        self::assertSame('close', $submission->action);
        self::assertSame(['reason' => 'done'], $submission->data);

        $command = new TransitionCommand('obj-1', $submission);
        self::assertSame('obj-1', $command->objectId);
        self::assertSame($submission, $command->submission);
    }

    public function testAGraphBlockKeepsTheBlockAndItsField(): void
    {
        $block = new LifecycleGraphBlock(['states' => ['open', 'closed']], 'status');
        self::assertSame(['states' => ['open', 'closed']], $block->block);
        self::assertSame('status', $block->field);
    }
}
