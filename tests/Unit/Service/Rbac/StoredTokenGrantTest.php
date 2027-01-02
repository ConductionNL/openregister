<?php

/**
 * Unit tests for StoredTokenGrant, the reader of a token grant's stored form.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\StoredTokenGrant;
use PHPUnit\Framework\TestCase;

/**
 * What StoredTokenGrant::read() makes of absent, malformed and full stored grants.
 */
final class StoredTokenGrantTest extends TestCase {

	/**
	 * An absent grant is null: the token keeps its holder's full rights.
	 *
	 * @return void
	 */
	public function testAbsentGrantIsNull(): void {
		$this->assertNull(actual: StoredTokenGrant::read(stored: null, tokenId: 'tok-1'));
	}//end testAbsentGrantIsNull()

	/**
	 * A grant that is not an array, or has no verb list, permits nothing.
	 *
	 * @return void
	 */
	public function testMalformedGrantPermitsNothing(): void {
		foreach (['not-a-grant', ['verbs' => 'read'], ['registers' => ['a']], false] as $stored) {
			$grant = StoredTokenGrant::read(stored: $stored, tokenId: 'tok-2');

			$this->assertNotNull(actual: $grant);
			$this->assertTrue(condition: $grant->isEmpty());
			$this->assertFalse(condition: $grant->permits('read'));
			$this->assertSame(expected: 'tok-2', actual: $grant->tokenId);
			$this->assertNull(actual: $grant->registers);
			$this->assertNull(actual: $grant->expiresAt);
		}
	}//end testMalformedGrantPermitsNothing()

	/**
	 * A full grant reads every field, with verbs and slugs as strings.
	 *
	 * @return void
	 */
	public function testFullGrantReadsEveryField(): void {
		$grant = StoredTokenGrant::read(
			stored: [
				'verbs' => ['read', 7],
				'registers' => ['zaken'],
				'schemas' => [],
				'match' => ['status' => 'open'],
				'expiresAt' => '2027-01-31T00:00:00+00:00',
				'rateLimit' => '60',
			],
			tokenId: 'tok-3'
		);

		$this->assertNotNull(actual: $grant);
		$this->assertSame(expected: ['read', '7'], actual: $grant->verbs);
		$this->assertSame(expected: ['zaken'], actual: $grant->registers);
		$this->assertSame(expected: [], actual: $grant->schemas);
		$this->assertSame(expected: ['status' => 'open'], actual: $grant->match);
		$this->assertSame(expected: '2027-01-31T00:00:00+00:00', actual: $grant->expiresAt?->format(DATE_ATOM));
		$this->assertSame(expected: 60, actual: $grant->rateLimit);
		$this->assertSame(expected: 'tok-3', actual: $grant->tokenId);
		$this->assertFalse(condition: $grant->covers(schemaSlug: 'zaak', registerSlug: 'zaken'));
	}//end testFullGrantReadsEveryField()

	/**
	 * Unreadable optional fields fall back to null rather than refusing the grant.
	 *
	 * @return void
	 */
	public function testUnreadableOptionalFieldsAreNull(): void {
		$grant = StoredTokenGrant::read(
			stored: [
				'verbs' => ['read'],
				'registers' => 'zaken',
				'match' => 'status=open',
				'expiresAt' => 'not a date',
				'rateLimit' => 'many',
			]
		);

		$this->assertNotNull(actual: $grant);
		$this->assertSame(expected: ['read'], actual: $grant->verbs);
		$this->assertNull(actual: $grant->registers);
		$this->assertNull(actual: $grant->schemas);
		$this->assertNull(actual: $grant->match);
		$this->assertNull(actual: $grant->expiresAt);
		$this->assertNull(actual: $grant->rateLimit);
		$this->assertSame(expected: '', actual: $grant->tokenId);
		$this->assertTrue(condition: $grant->covers(schemaSlug: 'zaak', registerSlug: 'zaken'));
	}//end testUnreadableOptionalFieldsAreNull()
}//end class
