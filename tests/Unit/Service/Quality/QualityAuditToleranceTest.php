<?php

/**
 * QualityAuditEvaluator: an audit tolerance must be a number from 0 to 1.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\Core\QualityScorerInterface;
use OCA\OpenRegister\Service\Quality\QualityAuditEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Quality\QualityAuditEvaluator::class)]
final class QualityAuditToleranceTest extends TestCase {

	private const FAULT = 'tolerance: a number from 0 to 1.';

	/**
	 * The faults of an audit with this tolerance.
	 *
	 * @param mixed $tolerance The tolerance.
	 *
	 * @return array<int, string>
	 */
	private function faults(mixed $tolerance): array {
		$evaluator = new QualityAuditEvaluator($this->createMock(QualityScorerInterface::class));

		return $evaluator->definitionFaults(['name' => 'a', 'tolerance' => $tolerance]);
	}//end faults()

	/**
	 * Numbers from 0 to 1, bounds included, are accepted.
	 *
	 * @return void
	 */
	public function testANumberFromZeroToOneIsAccepted(): void {
		foreach ([0, 1, 0.0, 0.25, 1.0] as $tolerance) {
			self::assertNotContains(self::FAULT, $this->faults($tolerance));
		}
	}//end testANumberFromZeroToOneIsAccepted()

	/**
	 * Numbers outside 0 to 1, numeric strings and a missing tolerance are refused.
	 *
	 * @return void
	 */
	public function testAnythingElseIsRefused(): void {
		foreach ([-1, 2, -0.01, 1.01, '0.5', null, true] as $tolerance) {
			self::assertContains(self::FAULT, $this->faults($tolerance));
		}
	}//end testAnythingElseIsRefused()
}//end class
