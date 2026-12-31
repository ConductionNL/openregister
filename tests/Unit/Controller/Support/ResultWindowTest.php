<?php

/**
 * ResultWindow: the paging envelope (total, page, pages, limit, offset) around
 * one page of results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Controller\Support\ResultWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResultWindow::class)]
final class ResultWindowTest extends TestCase {

	public function testThePageGivesTheOffset(): void {
		$window = (new ResultWindow(total: 45, limit: 10, offset: 0, page: 3))->over(results: [['id' => 1]]);

		$this->assertSame(expected: [['id' => 1]], actual: $window['results']);
		$this->assertSame(expected: 45, actual: $window['total']);
		$this->assertEquals(expected: 3, actual: $window['page']);
		$this->assertEquals(expected: 5, actual: $window['pages']);
		$this->assertSame(expected: 10, actual: $window['limit']);
		$this->assertSame(expected: 20, actual: $window['offset']);
	}//end testThePageGivesTheOffset()

	public function testTheOffsetGivesThePage(): void {
		$window = (new ResultWindow(total: 45, limit: 10, offset: 25, page: 1))->over(results: []);

		$this->assertEquals(expected: 3, actual: $window['page']);
		$this->assertSame(expected: 25, actual: $window['offset']);
	}//end testTheOffsetGivesThePage()

	public function testAnEmptyWindowStillHasOnePage(): void {
		$window = (new ResultWindow(total: 0, limit: 20))->over(results: []);

		$this->assertSame(expected: 0, actual: $window['total']);
		$this->assertEquals(expected: 1, actual: $window['pages']);
		$this->assertEquals(expected: 1, actual: $window['page']);
		$this->assertSame(expected: 0, actual: $window['offset']);
	}//end testAnEmptyWindowStillHasOnePage()

	public function testNullsAndOutOfRangeValuesFallBackToSafeOnes(): void {
		$window = (new ResultWindow(total: null, limit: 0, offset: -5, page: -2))->over(results: [1, 2, 3]);

		$this->assertSame(expected: 1, actual: $window['limit']);
		$this->assertSame(expected: 3, actual: $window['total']);
		$this->assertEquals(expected: 3, actual: $window['pages']);
		$this->assertEquals(expected: 1, actual: $window['page']);
		$this->assertSame(expected: 0, actual: $window['offset']);
	}//end testNullsAndOutOfRangeValuesFallBackToSafeOnes()

	public function testANullLimitUsesTwenty(): void {
		$window = (new ResultWindow(total: 41, limit: null))->over(results: []);

		$this->assertSame(expected: 20, actual: $window['limit']);
		$this->assertEquals(expected: 3, actual: $window['pages']);
	}//end testANullLimitUsesTwenty()
}//end class
