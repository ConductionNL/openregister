<?php

/**
 * ApiCallRoutes: the prefixes and moment of a callers-of-routes read reach the reader unchanged.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\ApiCall
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\ApiCall;

use DateTime;
use OCA\OpenRegister\Db\ApiCall\ApiCallRoutes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The routes and moment of one callers-of-routes read.
 */
#[CoversClass(ApiCallRoutes::class)]
final class ApiCallRoutesTest extends TestCase {

	/**
	 * The prefixes keep their order and duplicates, and the moment is the one given.
	 *
	 * @return void
	 */
	public function testThePrefixesAndMomentAreKeptAsGiven(): void {
		$from   = new DateTime('2026-08-01T00:00:00+00:00');
		$routes = new ApiCallRoutes(prefixes: ['/api/objects/b', '/api/objects/a', '/api/objects/b'], from: $from);

		$this->assertSame(['/api/objects/b', '/api/objects/a', '/api/objects/b'], $routes->prefixes);
		$this->assertSame($from, $routes->from);
	}//end testThePrefixesAndMomentAreKeptAsGiven()
}//end class
