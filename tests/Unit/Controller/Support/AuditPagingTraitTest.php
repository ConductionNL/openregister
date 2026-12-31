<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AuditPagingTrait;
use PHPUnit\Framework\TestCase;

/**
 * Pins the paging block both audit lists answer with: the total, the request's
 * page, limit and offset echoed back, and the page count rounded up.
 */
final class AuditPagingTraitTest extends TestCase {

	/**
	 * Call the trait's private static paging() through a class that uses it.
	 *
	 * @param int|float            $total  Rows in the whole list.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The paging block.
	 */
	private function page(int|float $total, array $params): array {
		$probe = new class {
			use AuditPagingTrait;

			/**
			 * Expose the private static helper.
			 *
			 * @param int|float            $total  Rows in the whole list.
			 * @param array<string, mixed> $params The request parameters.
			 *
			 * @return array<string, mixed> The paging block.
			 */
			public function run(int|float $total, array $params): array {
				return self::paging(total: $total, params: $params);
			}
		};

		return $probe->run(total: $total, params: $params);
	}

	public function testThePageCountRoundsUp(): void {
		$block = $this->page(total: 101, params: ['page' => 2, 'limit' => 50, 'offset' => 50]);

		$this->assertSame(
			['total' => 101, 'page' => 2, 'pages' => 3.0, 'limit' => 50, 'offset' => 50],
			$block
		);
	}

	public function testAnExactMultipleDoesNotAddAnEmptyPage(): void {
		$block = $this->page(total: 100, params: ['page' => 1, 'limit' => 50, 'offset' => 0]);

		$this->assertSame(2.0, $block['pages']);
		$this->assertSame(100, $block['total']);
	}

	public function testAnEmptyListHasNoPages(): void {
		$block = $this->page(total: 0, params: ['page' => 1, 'limit' => 25, 'offset' => 0]);

		$this->assertSame(0.0, $block['pages']);
	}
}
