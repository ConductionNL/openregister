<?php

/**
 * Unit tests for LifecycleOffEdgeMarks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks;
use PHPUnit\Framework\TestCase;

/**
 * Off-edge marks nest per object and release cleanly.
 */
class LifecycleOffEdgeMarksTest extends TestCase {

	/**
	 * Marks nest per object, the innermost app answers, and an unmarked leave changes nothing.
	 *
	 * @return void
	 */
	public function testMarksNestAndAnUnmarkedLeaveIsANoOp(): void {
		$marks = new LifecycleOffEdgeMarks();
		$marks->enter('u-1', 'opencatalogi');
		$marks->enter('u-1', 'dossiq');

		$marks->leave('u-2');
		$this->assertSame('dossiq', $marks->appFor('u-1'));
		$this->assertNull($marks->appFor('u-2'));

		$marks->leave('u-1');
		$this->assertSame('opencatalogi', $marks->appFor('u-1'));
		$marks->leave('u-1');
		$this->assertNull($marks->appFor('u-1'));
		$marks->leave('u-1');
		$this->assertNull($marks->appFor('u-1'));
	}//end testMarksNestAndAnUnmarkedLeaveIsANoOp()
}
