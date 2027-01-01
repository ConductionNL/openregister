<?php

/**
 * ObjectExport turns an export's content into a download: the file name from
 * the export's base name and the format's extension, and the format's media type.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Controller\Support
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectExport;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for the export download.
 */
#[CoversClass(ObjectExport::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ObjectExportTest extends TestCase {

	/**
	 * An export of the `zaken` register, filtered on status, named `zaken-2026`.
	 *
	 * @return ObjectExport
	 */
	private function export(): ObjectExport {
		return new ObjectExport(
			register: new Register(),
			schema: new Schema(),
			filters: ['status' => 'open'],
			filenameBase: 'zaken-2026'
		);
	}//end export()

	/**
	 * Each format, the file extension it is saved with and its media type.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function formats(): array {
		return [
			'csv'   => ['csv', 'zaken-2026.csv', 'text/csv'],
			'tsv'   => ['tsv', 'zaken-2026.tsv', 'text/tab-separated-values; charset=utf-8'],
			'json'  => ['json', 'zaken-2026.json', 'application/json'],
			'xml'   => ['xml', 'zaken-2026.xml', 'application/xml; charset=utf-8'],
			'pdf'   => ['pdf', 'zaken-2026.pdf', 'application/pdf'],
			'excel' => ['excel', 'zaken-2026.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
			'ods'   => ['ods', 'zaken-2026.ods', 'application/vnd.oasis.opendocument.spreadsheet'],
		];
	}//end formats()

	/**
	 * A download carries the content, the file name with the format's extension, and the format's media type.
	 *
	 * @param string $format      The export format.
	 * @param string $filename    The expected file name.
	 * @param string $contentType The expected media type.
	 *
	 * @return void
	 */
	#[DataProvider('formats')]
	public function testADownloadIsNamedAndTypedByItsFormat(string $format, string $filename, string $contentType): void {
		$response = $this->export()->download(format: $format, content: 'the exported rows');
		$headers  = $response->getHeaders();

		self::assertSame(expected: 'the exported rows', actual: $response->render());
		self::assertSame(expected: $contentType, actual: $headers['Content-Type']);
		self::assertStringContainsString(needle: 'filename=' . $filename, haystack: $headers['Content-Disposition']);
	}//end testADownloadIsNamedAndTypedByItsFormat()

	/**
	 * Excel is saved as xlsx, not as `.excel`: the format name and the extension differ.
	 *
	 * @return void
	 */
	public function testExcelIsSavedAsXlsx(): void {
		$disposition = $this->export()->download(format: 'excel', content: '')->getHeaders()['Content-Disposition'];

		self::assertStringNotContainsString(needle: '.excel', haystack: $disposition);
		self::assertStringEndsWith(suffix: '.xlsx', string: $disposition);
	}//end testExcelIsSavedAsXlsx()

	/**
	 * The export keeps the register, schema and filters it was built with, for the export run.
	 *
	 * @return void
	 */
	public function testTheExportKeepsWhatItWasBuiltWith(): void {
		$export = $this->export();

		self::assertSame(expected: ['status' => 'open'], actual: $export->filters);
		self::assertSame(expected: 'zaken-2026', actual: $export->filenameBase);
		self::assertInstanceOf(expected: Register::class, actual: $export->register);
		self::assertInstanceOf(expected: Schema::class, actual: $export->schema);
	}//end testTheExportKeepsWhatItWasBuiltWith()
}//end class
