<?php

/**
 * The change a materialised calculation reads: an object's uuid and the fields that changed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use Error;
use OCA\OpenRegister\Service\Calculation\ReferencedChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\ReferencedChange::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ReferencedChangeTest extends TestCase {

	public function testItKeepsTheUuidAndTheChangedFieldsItWasGiven(): void {
		$change = new ReferencedChange(uuid: 'a1b2c3', changed: ['price', 'currency']);

		$this->assertSame(expected: 'a1b2c3', actual: $change->uuid);
		$this->assertSame(expected: ['price', 'currency'], actual: $change->changed);
	}//end testItKeepsTheUuidAndTheChangedFieldsItWasGiven()

	public function testAChangeWithNoChangedFieldsStaysEmpty(): void {
		$change = new ReferencedChange(uuid: 'a1b2c3', changed: []);

		$this->assertSame(expected: [], actual: $change->changed);
	}//end testAChangeWithNoChangedFieldsStaysEmpty()

	public function testTheChangedFieldsCannotBeReplacedAfterwards(): void {
		$change = new ReferencedChange(uuid: 'a1b2c3', changed: ['price']);

		$this->expectException(exception: Error::class);

		$change->changed = ['other'];
	}//end testTheChangedFieldsCannotBeReplacedAfterwards()
}//end class
