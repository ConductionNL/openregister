<?php

/**
 * The helpers split out of DataSubjectRequestController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\DataSubjectRequestController;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private helpers directly; the routes have their own tests.
 */
class SplitUnitsU08fTest extends TestCase {

	/**
	 * An updated envelope answers 200 with it; a miss answers 404.
	 *
	 * @return void
	 */
	public function testAnUpdatedEnvelopeOrNotFound(): void {
		$method = new ReflectionMethod(DataSubjectRequestController::class, 'updatedOrNotFound');

		$updated = $method->invoke(null, ['object' => 'uuid-1', 'restricted' => true]);
		$this->assertSame(Http::STATUS_OK, $updated->getStatus());
		$this->assertSame(['object' => 'uuid-1', 'restricted' => true], $updated->getData());

		$missing = $method->invoke(null, null);
		$this->assertSame(Http::STATUS_NOT_FOUND, $missing->getStatus());
		$this->assertSame(['error' => 'Object not found, not authorised, or immutable'], $missing->getData());
	}//end testAnUpdatedEnvelopeOrNotFound()
}//end class
