<?php

/**
 * The page arithmetic and UTC moment of destroyed tombstones, and the object a mail lookup row names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Controller\Support\DestroyedTombstones;
use OCA\OpenRegister\Controller\Support\OwnMailReverseLookup;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helpers; the deleted-listing and mail routes have their own tests.
 */
class TombstonesAndMailLookupHelpersTest extends TestCase {

	/**
	 * A page takes the room left after the bin rows before it; no limit means no maximum.
	 *
	 * @return void
	 */
	public function testThePageTakesTheRoomLeftAfterTheBinRows(): void {
		$takeOf = new ReflectionMethod(DestroyedTombstones::class, 'takeOf');

		$this->assertSame(7, $takeOf->invoke(null, 10, 0, 3));
		$this->assertSame(10, $takeOf->invoke(null, 10, 20, 3));
		$this->assertSame(-5, $takeOf->invoke(null, 10, 0, 15));
		$this->assertNull($takeOf->invoke(null, 0, 0, 3));
	}//end testThePageTakesTheRoomLeftAfterTheBinRows()

	/**
	 * A moment is written in UTC; anything that is not a moment is null.
	 *
	 * @return void
	 */
	public function testAMomentIsWrittenInUtc(): void {
		$utcAtom = new ReflectionMethod(DestroyedTombstones::class, 'utcAtom');
		$moment  = new DateTime('2026-12-27 02:30:00', new DateTimeZone('Europe/Amsterdam'));

		$this->assertSame('2026-12-27T01:30:00+00:00', $utcAtom->invoke(null, $moment));
		$this->assertSame('Europe/Amsterdam', $moment->getTimezone()->getName());
		$this->assertNull($utcAtom->invoke(null, null));
	}//end testAMomentIsWrittenInUtc()

	/**
	 * A lookup row names its object by register, schema id and uuid; a missing field is ''.
	 *
	 * @return void
	 */
	public function testALookupRowNamesItsObject(): void {
		$rowRef = new ReflectionMethod(OwnMailReverseLookup::class, 'rowRef');

		$ref = $rowRef->invoke(null, ['register' => 5, 'schemaId' => 9, 'uuid' => 'o-1']);
		$this->assertSame('5', $ref->register);
		$this->assertSame('9', $ref->schema);
		$this->assertSame('o-1', $ref->id);

		$this->assertSame('', $rowRef->invoke(null, [])->id);
	}//end testALookupRowNamesItsObject()
}//end class
