<?php

/**
 * BulkQuotaTallyTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Object\SaveObjects\BulkQuotaTally},
 * the per-schema count a bulk save admits rows against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects;

use OCA\OpenRegister\Service\Object\SaveObjects\BulkQuotaTally;
use PHPUnit\Framework\TestCase;

/**
 * Rows are admitted until stored plus admitted reaches the limit; an unknown count admits none.
 */
final class BulkQuotaTallyTest extends TestCase {

	/**
	 * Admission stops exactly at the limit and held() counts stored plus admitted.
	 *
	 * @return void
	 */
	public function testAdmitsUpToTheLimit(): void {
		$tally = new BulkQuotaTally(schemaRef: '9', schemaSlug: 'zaak', limit: 5, stored: 3);

		$this->assertSame(3, $tally->held());
		$this->assertTrue($tally->admit());
		$this->assertTrue($tally->admit());
		$this->assertFalse($tally->admit(), 'stored 3 + admitted 2 is the limit');
		$this->assertSame(2, $tally->admitted);
		$this->assertSame(5, $tally->held());
	}//end testAdmitsUpToTheLimit()

	/**
	 * A schema already over its limit admits nothing.
	 *
	 * @return void
	 */
	public function testOverTheLimitAdmitsNothing(): void {
		$tally = new BulkQuotaTally(schemaRef: '9', schemaSlug: 'zaak', limit: 2, stored: 4);

		$this->assertFalse($tally->admit());
		$this->assertSame(0, $tally->admitted);
	}//end testOverTheLimitAdmitsNothing()

	/**
	 * An unknown stored count fails closed: nothing is admitted.
	 *
	 * @return void
	 */
	public function testUnknownStoredCountAdmitsNothing(): void {
		$tally = new BulkQuotaTally(schemaRef: '9', schemaSlug: 'zaak', limit: 100, stored: null);

		$this->assertFalse($tally->admit());
		$this->assertSame(0, $tally->held());
	}//end testUnknownStoredCountAdmitsNothing()
}//end class
