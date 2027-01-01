<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Hinge\ReferencedByRequest}.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hinge
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hinge;

use OCA\OpenRegister\Service\Hinge\ReferencedByRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A reverse-view request carries the caller's query and access flag as given.
 */
#[CoversClass(ReferencedByRequest::class)]
final class ReferencedByRequestTest extends TestCase {

	public function testItCarriesTheQueryAndTheAccessFlagAsGiven(): void {
		$request = new ReferencedByRequest(query: ['_schema' => 'melding', '_limit' => 2], rbac: false);

		self::assertSame(expected: ['_schema' => 'melding', '_limit' => 2], actual: $request->query);
		self::assertFalse(condition: $request->rbac);
	}//end testItCarriesTheQueryAndTheAccessFlagAsGiven()
}//end class
