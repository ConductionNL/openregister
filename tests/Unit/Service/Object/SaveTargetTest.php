<?php

/**
 * SaveTarget: the object a save writes to and the row already found for it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\SaveTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A save target carries the uuid and the stored row it was built with, and is a create target by default.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveTarget::class)]
final class SaveTargetTest extends TestCase {

	public function testATargetWithoutArgumentsIsACreateWithNoStoredRow(): void {
		$target = new SaveTarget();

		self::assertNull(actual: $target->uuid);
		self::assertNull(actual: $target->stored);
	}//end testATargetWithoutArgumentsIsACreateWithNoStoredRow()

	public function testATargetKeepsItsUuidAndTheRowTheCheckFound(): void {
		$stored = new ObjectEntity();
		$target = new SaveTarget(uuid: 'u-1', stored: $stored);

		self::assertSame(expected: 'u-1', actual: $target->uuid);
		self::assertSame(expected: $stored, actual: $target->stored);
	}//end testATargetKeepsItsUuidAndTheRowTheCheckFound()
}//end class
