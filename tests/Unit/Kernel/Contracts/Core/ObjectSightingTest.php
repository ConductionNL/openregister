<?php

/**
 * A sighting carries the values it was given, and defaults the optional ones to null.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSighting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectSighting::class)]
class ObjectSightingTest extends TestCase {

	/**
	 * Every value given is kept as given.
	 *
	 * @return void
	 */
	public function testKeepsTheValuesItWasGiven(): void {
		$seenAt   = new DateTime('2026-01-02T03:04:05+00:00');
		$sighting = new ObjectSighting(userId: 'piet', objectUuid: 'u-1', register: '5', schema: '7', seenAt: $seenAt);

		$this->assertSame('piet', $sighting->userId);
		$this->assertSame('u-1', $sighting->objectUuid);
		$this->assertSame('5', $sighting->register);
		$this->assertSame('7', $sighting->schema);
		$this->assertSame($seenAt, $sighting->seenAt);
	}//end testKeepsTheValuesItWasGiven()

	/**
	 * Register, schema and time are unknown unless given.
	 *
	 * @return void
	 */
	public function testTheOptionalValuesDefaultToNull(): void {
		$sighting = new ObjectSighting(userId: 'anna', objectUuid: 'u-2');

		$this->assertNull($sighting->register);
		$this->assertNull($sighting->schema);
		$this->assertNull($sighting->seenAt);
	}//end testTheOptionalValuesDefaultToNull()
}//end class
