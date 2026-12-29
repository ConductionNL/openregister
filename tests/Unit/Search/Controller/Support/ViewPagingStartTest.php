<?php

/**
 * ViewPaging: a page below 1 or a negative offset starts at the first view, never at the end of the list.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\ViewPaging::class)]
class ViewPagingStartTest extends TestCase {

	/**
	 * Parameters that point before the first view, and the page they get.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: list<string>}>
	 */
	public static function beforeTheStart(): array {
		return [
			'page zero' => [['_limit' => 3, '_page' => 0], ['a', 'b', 'c']],
			'a negative page' => [['_limit' => 3, '_page' => '-2'], ['a', 'b', 'c']],
			'a negative offset' => [['_limit' => 3, '_offset' => -2], ['a', 'b', 'c']],
			'page one is still the first page' => [['_limit' => 3, '_page' => 1], ['a', 'b', 'c']],
			'a positive offset still moves the page' => [['_limit' => 3, '_offset' => 2], ['c', 'd', 'e']],
		];
	}//end beforeTheStart()

	/**
	 * A page below 1 or a negative offset starts at the first view.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param list<string>         $views  The views expected, by name.
	 *
	 * @return void
	 */
	#[DataProvider('beforeTheStart')]
	public function testAPageBeforeTheStartIsTheFirstPage(array $params, array $views): void {
		$this->assertSame($views, (new ViewPaging())->pageOf(['a', 'b', 'c', 'd', 'e', 'f', 'g'], $params));
	}//end testAPageBeforeTheStartIsTheFirstPage()
}//end class
