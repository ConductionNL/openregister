<?php

/**
 * Tests for a confirmed column mapping of a record import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport;

use OCA\OpenRegister\Service\Import\RecordImport\ConfirmedMapping;
use PHPUnit\Framework\TestCase;

/**
 * ConfirmedMapping says whether rows only create, states it, and turns a row into object data.
 */
final class ConfirmedMappingTest extends TestCase {

	/**
	 * Without an identifying column every row creates, and the statement says so.
	 *
	 * @return void
	 */
	public function testWithoutAnIdentifierEveryRowCreates(): void {
		$mapping = new ConfirmedMapping(map: ['Naam' => 'name'], ignored: [], identifier: null);

		self::assertTrue(condition: $mapping->createsOnly());
		self::assertSame(
			expected: 'No identifying column is nominated: every row will be created as a new object.',
			actual: $mapping->statement()
		);
	}//end testWithoutAnIdentifierEveryRowCreates()

	/**
	 * With an identifying column a matching row updates, and the statement names the column.
	 *
	 * @return void
	 */
	public function testWithAnIdentifierAMatchUpdates(): void {
		$mapping = new ConfirmedMapping(map: ['Nummer' => 'number'], ignored: ['Opmerking'], identifier: 'Nummer');

		self::assertFalse(condition: $mapping->createsOnly());
		self::assertSame(
			expected: 'A row whose "Nummer" matches an existing object updates it; any other row is created.',
			actual: $mapping->statement()
		);
	}//end testWithAnIdentifierAMatchUpdates()

	/**
	 * Mapped columns become properties; empty, null, missing and unmapped columns are left out.
	 *
	 * @return void
	 */
	public function testApplyKeepsOnlyMappedValues(): void {
		$mapping = new ConfirmedMapping(
			map: ['Naam' => 'name', 'Nummer' => 'number', 'Plaats' => 'city', 'Leeg' => 'empty', 'Nul' => 'zero'],
			ignored: ['Opmerking'],
			identifier: 'Nummer'
		);

		self::assertSame(
			expected: ['name' => 'Anna', 'number' => 7, 'zero' => '0'],
			actual: $mapping->apply(values: ['Naam' => 'Anna', 'Nummer' => 7, 'Leeg' => '', 'Nul' => '0', 'Opmerking' => 'skip'])
		);
	}//end testApplyKeepsOnlyMappedValues()
}//end class
