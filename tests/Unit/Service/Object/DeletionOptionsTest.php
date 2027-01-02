<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\DeletionOptions;
use PHPUnit\Framework\TestCase;

/**
 * DeletionOptions carries how one delete runs; the root delete is the one without an original object.
 */
final class DeletionOptionsTest extends TestCase {

	public function testTheDefaultsDescribeAPlainRootDelete(): void {
		$options = new DeletionOptions();

		$this->assertTrue($options->isRoot());
		$this->assertFalse($options->scoped);
		$this->assertFalse($options->permanent);
		$this->assertNull($options->preResolved);
		$this->assertNull($options->actingUserId);
		$this->assertNull($options->reach);
	}//end testTheDefaultsDescribeAPlainRootDelete()

	public function testADeleteCascadedFromAnotherObjectIsNotTheRoot(): void {
		$options = new DeletionOptions(originalObjectId: 'parent-uuid', permanent: true, actingUserId: 'ann');

		$this->assertFalse($options->isRoot());
		$this->assertTrue($options->permanent);
		$this->assertSame('ann', $options->actingUserId);
	}//end testADeleteCascadedFromAnotherObjectIsNotTheRoot()

	public function testAnEmptyOriginalIdStillMarksACascadedDelete(): void {
		$this->assertFalse((new DeletionOptions(originalObjectId: ''))->isRoot());
	}//end testAnEmptyOriginalIdStillMarksACascadedDelete()
}//end class
