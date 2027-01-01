<?php

/**
 * RegisterImportRouteTest: an import route answers with its path and method, success or failure.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\RegisterImportRoute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RegisterImportRoute::class)]
class RegisterImportRouteTest extends TestCase {

	/**
	 * A succeeded import carries success, path, method and the app's message.
	 *
	 * @return void
	 */
	public function testSucceededCarriesTheRouteAndMessage(): void {
		$route = new RegisterImportRoute(path: 'app', via: 'app importer');

		$this->assertSame(
			['success' => true, 'path' => 'app', 'via' => 'app importer', 'message' => 'Imported'],
			$route->succeeded(message: 'Imported')
		);
	}//end testSucceededCarriesTheRouteAndMessage()

	/**
	 * A failed import carries success false, the same route and the reason.
	 *
	 * @return void
	 */
	public function testFailedCarriesTheRouteAndReason(): void {
		$route = new RegisterImportRoute(path: 'openregister', via: 'configuration import');

		$this->assertSame(
			['success' => false, 'path' => 'openregister', 'via' => 'configuration import', 'message' => 'No register file'],
			$route->failed(message: 'No register file')
		);
	}//end testFailedCarriesTheRouteAndReason()
}//end class
