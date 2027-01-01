<?php

/**
 * OpenRegister ViewPagingTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Search\Controller\Support\ViewPaging;
use OCA\OpenRegister\Search\Db\View;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A `_limit` below 1 never drops views from the end of the list.
 */
#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\ViewPaging::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
class ViewPagingTest extends TestCase {

	/**
	 * Seven views, named v1 to v7 in list order.
	 *
	 * @return array<int, View>
	 */
	private function sevenViews(): array {
		$views = [];
		for ($number = 1; $number <= 7; $number++) {
			$view = new View();
			$view->setName('v'.$number);
			$views[] = $view;
		}

		return $views;
	}

	/**
	 * The names of a page, in order.
	 *
	 * @param array<int, View> $page The page.
	 *
	 * @return list<string>
	 */
	private function names(array $page): array {
		return array_values(array_map(static fn (View $view): string => (string) $view->getName(), $page));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function limitsBelowOne(): array {
		return [
			'negative limit'               => [['_limit' => '-2']],
			'zero limit'                   => [['_limit' => '0']],
			'zero limit on the first page' => [['_limit' => 0, '_page' => 1]],
		];
	}

	#[DataProvider('limitsBelowOne')]
	public function testALimitBelowOneReturnsEveryView(array $params): void {
		$page = (new ViewPaging())->pageOf($this->sevenViews(), $params);

		$this->assertSame(['v1', 'v2', 'v3', 'v4', 'v5', 'v6', 'v7'], $this->names($page));
	}

	public function testAZeroLimitStillStartsAtTheOffset(): void {
		$page = (new ViewPaging())->pageOf($this->sevenViews(), ['_limit' => '0', '_offset' => '5']);

		$this->assertSame(['v6', 'v7'], $this->names($page));
	}

	public function testAPositiveLimitStillPages(): void {
		$paging = new ViewPaging();

		$this->assertSame(['v4', 'v5', 'v6'], $this->names($paging->pageOf($this->sevenViews(), ['_limit' => '3', '_page' => '2'])));
		$this->assertSame(['v3', 'v4'], $this->names($paging->pageOf($this->sevenViews(), ['_limit' => '2', '_offset' => '2'])));
	}

	public function testNoLimitReturnsEveryView(): void {
		$this->assertCount(7, (new ViewPaging())->pageOf($this->sevenViews(), []));
	}
}
