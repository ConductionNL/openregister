<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorParts;
use OCA\OpenRegister\Service\Flow\Timer\SlaDayWalk;
use OCA\OpenRegister\Service\Flow\Timer\SlaDeclaration;
use OCA\OpenRegister\Service\Flow\Timer\WorkingDayRoll;
use PHPUnit\Framework\TestCase;

/**
 * Pins the three collaborators SlaCalculator reads through its parts: a
 * declaration reader, a working-day roll and a day walk, each its own instance.
 */
final class SlaCalculatorPartsTest extends TestCase {

	public function testItBuildsTheDeclarationRollAndWalk(): void {
		$parts = new SlaCalculatorParts();

		$this->assertInstanceOf(SlaDeclaration::class, $parts->declarations);
		$this->assertInstanceOf(WorkingDayRoll::class, $parts->workingDayRoll);
		$this->assertInstanceOf(SlaDayWalk::class, $parts->walk);
	}

	public function testEachCalculatorGetsItsOwnParts(): void {
		$one = new SlaCalculatorParts();
		$two = new SlaCalculatorParts();

		$this->assertNotSame($one->declarations, $two->declarations);
		$this->assertNotSame($one->workingDayRoll, $two->workingDayRoll);
		$this->assertNotSame($one->walk, $two->walk);
	}
}
