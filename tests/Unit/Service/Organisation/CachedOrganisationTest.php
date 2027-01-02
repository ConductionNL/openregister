<?php

/**
 * Tests for CachedOrganisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use DateTime;
use OCA\OpenRegister\Service\Organisation\CachedOrganisation;
use PHPUnit\Framework\TestCase;

/**
 * A cached organisation comes back with its fields and timestamps.
 */
class CachedOrganisationTest extends TestCase {

	/**
	 * The plain fields are restored and a missing one stays unset.
	 *
	 * @return void
	 */
	public function testThePlainFieldsAreRestored(): void {
		$organisation = (new CachedOrganisation())->restore(
			cachedData: ['uuid' => 'u-1', 'name' => 'Acme', 'owner' => 'alice', 'description' => null]
		);

		self::assertSame(expected: 'u-1', actual: $organisation->getUuid());
		self::assertSame(expected: 'Acme', actual: $organisation->getName());
		self::assertSame(expected: 'alice', actual: $organisation->getOwner());
		self::assertNull(actual: $organisation->getDescription());
	}//end testThePlainFieldsAreRestored()

	/**
	 * A string timestamp is parsed and a DateTime is kept.
	 *
	 * @return void
	 */
	public function testTimestampsAreParsedOrKept(): void {
		$updated      = new DateTime('2026-02-03 04:05:06');
		$organisation = (new CachedOrganisation())->restore(
			cachedData: ['created' => '2026-01-02 03:04:05', 'updated' => $updated]
		);

		self::assertSame(expected: '2026-01-02 03:04:05', actual: $organisation->getCreated()->format('Y-m-d H:i:s'));
		self::assertSame(expected: $updated, actual: $organisation->getUpdated());
	}//end testTimestampsAreParsedOrKept()

	/**
	 * A timestamp that is neither a string nor a DateTime is dropped.
	 *
	 * @return void
	 */
	public function testAnythingElseAsATimestampIsDropped(): void {
		$organisation = (new CachedOrganisation())->restore(cachedData: ['created' => 12345, 'updated' => ['x']]);

		self::assertNull(actual: $organisation->getCreated());
		self::assertNull(actual: $organisation->getUpdated());
	}//end testAnythingElseAsATimestampIsDropped()
}//end class
