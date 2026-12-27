<?php

/**
 * How a filter value is compared with the value found, per declared type.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison;
use PHPUnit\Framework\TestCase;

/**
 * FilterValueComparison::same: numbers and booleans by value, anything else as text.
 */
class FilterValueComparisonSameTest extends TestCase {

	public function testNumbersCompareByValue(): void {
		$compare = new FilterValueComparison();

		$this->assertTrue($compare->same(actual: '3.0', expected: 3, type: 'number'));
		$this->assertTrue($compare->same(actual: 7, expected: '7', type: 'integer'));
		$this->assertFalse($compare->same(actual: 7, expected: 8, type: 'integer'));
	}

	public function testANonNumericValueOfANumberTypeComparesAsText(): void {
		$compare = new FilterValueComparison();

		$this->assertTrue($compare->same(actual: 'n/a', expected: 'n/a', type: 'number'));
		$this->assertFalse($compare->same(actual: '3.0', expected: 'three', type: 'number'));
	}

	public function testBooleansCompareByMeaning(): void {
		$compare = new FilterValueComparison();

		$this->assertTrue($compare->same(actual: true, expected: 'true', type: 'boolean'));
		$this->assertTrue($compare->same(actual: '0', expected: false, type: 'boolean'));
		$this->assertFalse($compare->same(actual: '1', expected: 'false', type: 'boolean'));
	}

	public function testAnUnreadableBooleanComparesAsText(): void {
		$compare = new FilterValueComparison();

		$this->assertTrue($compare->same(actual: 'yes', expected: 'yes', type: 'boolean'));
		$this->assertFalse($compare->same(actual: 'yes', expected: true, type: 'boolean'));
	}

	public function testOtherTypesCompareAsText(): void {
		$compare = new FilterValueComparison();

		$this->assertFalse($compare->same(actual: '3.0', expected: 3, type: 'string'));
		$this->assertTrue($compare->same(actual: 3, expected: '3', type: 'string'));
	}
}
