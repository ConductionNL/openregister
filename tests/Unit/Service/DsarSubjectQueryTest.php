<?php

/**
 * DsarSubjectQueryTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Service\DsarSubjectQuery;
use PHPUnit\Framework\TestCase;

/**
 * The data subject of a DSAR lookup: identifier, optional type filter and match mode.
 */
class DsarSubjectQueryTest extends TestCase {

	/**
	 * The query keeps the values it was built with.
	 *
	 * @return void
	 */
	public function testItKeepsTheValuesItWasBuiltWith(): void {
		$query = new DsarSubjectQuery(subject: 'a@b.nl', type: 'email', mode: 'exact');

		$this->assertSame('a@b.nl', $query->subject);
		$this->assertSame('email', $query->type);
		$this->assertSame('exact', $query->mode);
	}//end testItKeepsTheValuesItWasBuiltWith()

	/**
	 * Trimming removes the whitespace around the subject only and returns a new query.
	 *
	 * @return void
	 */
	public function testTrimmedStripsOnlyTheSubjectWhitespace(): void {
		$query   = new DsarSubjectQuery(subject: "  a b@c.nl \n", type: null, mode: 'ilike');
		$trimmed = $query->trimmed();

		$this->assertNotSame($query, $trimmed);
		$this->assertSame('a b@c.nl', $trimmed->subject);
		$this->assertNull($trimmed->type);
		$this->assertSame('ilike', $trimmed->mode);
		$this->assertSame("  a b@c.nl \n", $query->subject);
	}//end testTrimmedStripsOnlyTheSubjectWhitespace()

	/**
	 * The subject cannot be changed after the query is built.
	 *
	 * @return void
	 */
	public function testTheSubjectCannotChange(): void {
		$query = new DsarSubjectQuery(subject: 'x', type: null, mode: 'exact');

		$this->expectException(Error::class);
		$query->subject = 'y';
	}//end testTheSubjectCannotChange()
}//end class
