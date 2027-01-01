<?php

/**
 * Unit tests for WriteTarget.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\WriteTarget;
use PHPUnit\Framework\TestCase;

/**
 * The target of one write carries the uuid and the stored row it was given.
 */
class WriteTargetTest extends TestCase {
	/**
	 * A write description with a stored row hands both on.
	 *
	 * @return void
	 */
	public function testFromWriteKeepsUuidAndStoredRow(): void {
		$stored = new ObjectEntity();

		$target = WriteTarget::fromWrite(write: ['uuid' => 'u-1', 'stored' => $stored]);

		$this->assertSame(expected: 'u-1', actual: $target->uuid);
		$this->assertSame(expected: $stored, actual: $target->stored);
	}//end testFromWriteKeepsUuidAndStoredRow()

	/**
	 * A create has no uuid and no stored row.
	 *
	 * @return void
	 */
	public function testFromWriteWithoutStoredRowIsNull(): void {
		$target = WriteTarget::fromWrite(write: ['uuid' => null]);

		$this->assertNull(actual: $target->uuid);
		$this->assertNull(actual: $target->stored);
	}//end testFromWriteWithoutStoredRowIsNull()
}//end class
