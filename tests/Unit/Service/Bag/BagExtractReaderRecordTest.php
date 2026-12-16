<?php

/**
 * BagExtractReader: how one record maps to nummeraanduiding data.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Bag;

use OCA\OpenRegister\Service\Bag\BagExtractReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BagExtractReader::class)]
final class BagExtractReaderRecordTest extends TestCase {

	public function testValuesAreTrimmedAndBlankOrNullCellsLeaveTheirPropertyOpen(): void {
		$data = BagExtractReader::mapRecord(
			[' Identificatie ' => ' 0599200000000001 ', 'postcode' => '   ', 'straat' => null, 'openbare_ruimte_naam' => 'Lindelaan', 'huisnummer' => 7]
		);

		$this->assertSame(['identificatie' => '0599200000000001', 'openbareRuimteNaam' => 'Lindelaan', 'huisnummer' => 7], $data);
	}

	public function testANumericIdentificatieBecomesAString(): void {
		$this->assertSame(['identificatie' => '42'], BagExtractReader::mapRecord(['identificatie' => 42]));
	}

	public function testARecordWithoutAScalarIdentificatieIsNoRow(): void {
		$this->assertNull(BagExtractReader::mapRecord(['identificatie' => ['x'], 'postcode' => '2611AB']));
		$this->assertNull(BagExtractReader::mapRecord(['postcode' => '2611AB']));
		$this->assertNull(BagExtractReader::mapRecord(['onbekend' => 'x']));
	}

	public function testAnEmptyFirstColumnLetsALaterColumnForTheSamePropertyFillIt(): void {
		$data = BagExtractReader::mapRecord(['identificatie' => '1', 'straat' => '', 'openbareruimtenaam' => 'Dorpsstraat']);

		$this->assertSame('Dorpsstraat', $data['openbareRuimteNaam']);
	}
}
