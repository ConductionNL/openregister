<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CaseTimerArmRun::purpose directly: the timer's purpose from its config,
 * as a string.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Case\CaseTimerArmRun;
use PHPUnit\Framework\TestCase;

class CaseTimerArmRunTest extends TestCase
{
    public function testPurposeComesFromTheConfig(): void
    {
        $run = new CaseTimerArmRun(new CaseItem(), ['purpose' => 'reminder', 'after' => 'P2D'], 'ines');

        $this->assertSame('reminder', $run->purpose());
        $this->assertSame('ines', $run->actor);
    }

    public function testNonStringPurposeIsCast(): void
    {
        $this->assertSame('7', (new CaseTimerArmRun(new CaseItem(), ['purpose' => 7], null))->purpose());
    }
}
