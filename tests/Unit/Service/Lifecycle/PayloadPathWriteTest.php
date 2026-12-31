<?php

/**
 * PayloadPathWriteTest: one leaf is written at a path into a payload.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\PayloadPathWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The leaf lands at its path; parents are created or replaced, siblings are kept.
 */
#[CoversClass(PayloadPathWrite::class)]
final class PayloadPathWriteTest extends TestCase {

	/**
	 * A one-segment path sets a top-level key and keeps the others.
	 *
	 * @return void
	 */
	public function testASingleSegmentSetsTheTopLevelKey(): void {
		$data = (new PayloadPathWrite(path: ['reason'], value: 'late'))->into(data: ['other' => 1]);

		$this->assertSame(expected: ['other' => 1, 'reason' => 'late'], actual: $data);
	}//end testASingleSegmentSetsTheTopLevelKey()

	/**
	 * A nested path creates its parents and keeps the stored siblings beside the leaf.
	 *
	 * @return void
	 */
	public function testANestedPathCreatesParentsAndKeepsSiblings(): void {
		$write = new PayloadPathWrite(path: ['feedback', 'route', 'code'], value: 'mas');

		$this->assertSame(
			expected: ['feedback' => ['route' => ['code' => 'mas']]],
			actual: $write->into(data: [])
		);
		$this->assertSame(
			expected: ['feedback' => ['note' => 'x', 'route' => ['code' => 'mas']]],
			actual: $write->into(data: ['feedback' => ['note' => 'x']])
		);
	}//end testANestedPathCreatesParentsAndKeepsSiblings()

	/**
	 * A parent that holds no map is replaced by one, and the leaf replaces a stored map whole.
	 *
	 * @return void
	 */
	public function testAScalarParentIsReplacedAndTheLeafReplacesWhole(): void {
		$this->assertSame(
			expected: ['feedback' => ['route' => 'mas']],
			actual: (new PayloadPathWrite(path: ['feedback', 'route'], value: 'mas'))->into(data: ['feedback' => 'text'])
		);
		$this->assertSame(
			expected: ['feedback' => ['route' => ['b' => 2]]],
			actual: (new PayloadPathWrite(path: ['feedback', 'route'], value: ['b' => 2]))->into(data: ['feedback' => ['route' => ['a' => 1]]])
		);
	}//end testAScalarParentIsReplacedAndTheLeafReplacesWhole()
}//end class
