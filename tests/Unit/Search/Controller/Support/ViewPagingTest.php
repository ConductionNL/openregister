<?php

/**
 * ViewPaging: a page of the view list by `_limit` and `_page` or `_offset`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Search\Controller\Support\ViewPaging;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Controller\Support\ViewPaging
 */
class ViewPagingTest extends TestCase {

	/**
	 * Request parameters and the views they select out of `a` to `g`.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
	 */
	public static function pages(): array {
		return [
			'no limit returns every view' => [['_page' => 2, '_offset' => 3], ['a', 'b', 'c', 'd', 'e', 'f', 'g']],
			'a null limit returns every view' => [['_limit' => null], ['a', 'b', 'c', 'd', 'e', 'f', 'g']],
			'a limit alone starts at the first view' => [['_limit' => 3], ['a', 'b', 'c']],
			'the second page' => [['_limit' => 3, '_page' => 2], ['d', 'e', 'f']],
			'the last page is short' => [['_limit' => 3, '_page' => 3], ['g']],
			'a page past the end is empty' => [['_limit' => 3, '_page' => 4], []],
			'an offset' => [['_limit' => 2, '_offset' => 4], ['e', 'f']],
			'the page wins over the offset' => [['_limit' => 2, '_page' => 2, '_offset' => 5], ['c', 'd']],
			'parameters as query strings' => [['_limit' => '2', '_page' => '3'], ['e', 'f']],
		];
	}//end pages()

	/**
	 * The page of views the parameters select.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param list<string>         $views  The views expected, by name.
	 *
	 * @return void
	 */
	#[DataProvider('pages')]
	public function testTheParametersSelectAPage(array $params, array $views): void {
		$this->assertSame($views, (new ViewPaging())->pageOf(['a', 'b', 'c', 'd', 'e', 'f', 'g'], $params));
	}//end testTheParametersSelectAPage()
}//end class
