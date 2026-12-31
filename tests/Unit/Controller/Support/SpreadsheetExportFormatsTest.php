<?php

/**
 * SpreadsheetExportFormats writes the workbook straight to the output stream and
 * serves it as a typed xlsx or ods download.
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

use OCA\OpenRegister\Controller\Support\ExportServiceLookup;
use OCA\OpenRegister\Controller\Support\ObjectExport;
use OCA\OpenRegister\Controller\Support\ObjectExportBookkeeping;
use OCA\OpenRegister\Controller\Support\SpreadsheetExportFormats;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\SpreadsheetExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the xlsx and ods downloads of an object export.
 */
#[CoversClass(SpreadsheetExportFormats::class)]
class SpreadsheetExportFormatsTest extends TestCase {

	/**
	 * The formats over an exporter that returns a two-row workbook.
	 *
	 * @return SpreadsheetExportFormats
	 */
	private function formats(): SpreadsheetExportFormats {
		$spreadsheet = new Spreadsheet();
		$sheet       = $spreadsheet->getActiveSheet();
		$sheet->fromArray([['id', 'title'], ['1', 'Zaak A'], ['2', 'Zaak B']]);

		$exporter = $this->createMock(originalClassName: SpreadsheetExporterInterface::class);
		$exporter->method('exportToExcel')->willReturn($spreadsheet);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no recorder'));
		$lookup = new ExportServiceLookup(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$books  = new ObjectExportBookkeeping(lookup: $lookup);

		return new SpreadsheetExportFormats(exporter: $exporter, books: $books);
	}//end formats()

	/**
	 * The export under test.
	 *
	 * @return ObjectExport
	 */
	private function export(): ObjectExport {
		return new ObjectExport(register: new Register(), schema: new Schema(), filters: [], filenameBase: 'zaken-2026');
	}//end export()

	/**
	 * The Excel download is the workbook written to the output stream (a real xlsx file), with the xlsx media type and an attachment name.
	 *
	 * @return void
	 */
	public function testExcelIsTheWorkbookWrittenToTheOutputAsAnXlsxDownload(): void {
		$response = $this->formats()->excel(export: $this->export(), request: new ObjectExportRequest());
		$content  = $response->render();
		$headers  = $response->getHeaders();

		self::assertSame(expected: 'PK', actual: substr($content, 0, 2), message: 'An xlsx file is a zip archive');
		self::assertSame(expected: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', actual: $headers['Content-Type']);
		self::assertStringContainsString(needle: 'attachment', haystack: $headers['Content-Disposition']);
		self::assertStringContainsString(needle: 'filename=zaken-2026.xlsx', haystack: $headers['Content-Disposition']);

		$file = tempnam(sys_get_temp_dir(), 'xlsx');
		file_put_contents($file, $content);
		try {
			$rows = IOFactory::load($file)->getActiveSheet()->toArray();
		} finally {
			unlink($file);
		}

		self::assertSame(expected: [['id', 'title'], ['1', 'Zaak A'], ['2', 'Zaak B']], actual: $rows);
	}//end testExcelIsTheWorkbookWrittenToTheOutputAsAnXlsxDownload()

	/**
	 * The ods download is typed and named as ods, not as xlsx.
	 *
	 * @return void
	 */
	public function testOdsIsServedAsAnOdsDownload(): void {
		$response = $this->formats()->ods(export: $this->export(), request: new ObjectExportRequest());
		$headers  = $response->getHeaders();

		self::assertSame(expected: 'PK', actual: substr($response->render(), 0, 2));
		self::assertSame(expected: 'application/vnd.oasis.opendocument.spreadsheet', actual: $headers['Content-Type']);
		self::assertStringContainsString(needle: 'filename=zaken-2026.ods', haystack: $headers['Content-Disposition']);
	}//end testOdsIsServedAsAnOdsDownload()
}//end class
