<?php

/**
 * Tests for reading the records of a CSV BAG extract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Bag
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Bag;

use OCA\OpenRegister\Service\Bag\BagCsvRecords;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BagCsvRecords.
 */
class BagCsvRecordsTest extends TestCase {

	/**
	 * The records read from a CSV text.
	 *
	 * @param string $csv The file contents.
	 *
	 * @return array<int, array> The records.
	 */
	private function read(string $csv): array {
		$handle = fopen('php://memory', 'r+');
		fwrite($handle, $csv);
		rewind($handle);

		$records = iterator_to_array((new BagCsvRecords())->records(handle: $handle), false);
		fclose($handle);

		return $records;
	}//end read()

	/**
	 * A comma header keys each line; quoted values keep their comma.
	 *
	 * @return void
	 */
	public function testCommaHeaderKeysEachLine(): void {
		$this->assertSame(
			[
				['identificatie' => '1', 'straat' => 'Dorpsstraat, oost'],
				['identificatie' => '2', 'straat' => 'Kerkweg'],
			],
			$this->read("identificatie,straat\n1,\"Dorpsstraat, oost\"\n2,Kerkweg\n")
		);
	}//end testCommaHeaderKeysEachLine()

	/**
	 * A semicolon header with a byte-order mark and CRLF endings reads as semicolon-separated.
	 *
	 * @return void
	 */
	public function testSemicolonHeaderWithBomAndCrlf(): void {
		$this->assertSame(
			[['identificatie' => '1', 'postcode' => '1234AB', 'huisnummer' => '5']],
			$this->read("\xEF\xBB\xBFidentificatie;postcode;huisnummer\r\n1;1234AB;5\r\n")
		);
	}//end testSemicolonHeaderWithBomAndCrlf()

	/**
	 * Blank lines and lines of the wrong width are skipped; an empty file has no records.
	 *
	 * @return void
	 */
	public function testBlankAndMisalignedLinesAreSkipped(): void {
		$this->assertSame(
			[['a' => '1', 'b' => '2']],
			$this->read("a,b\n\n1,2\n3\n4,5,6\n")
		);
		$this->assertSame([], $this->read(''));
	}//end testBlankAndMisalignedLinesAreSkipped()
}//end class
