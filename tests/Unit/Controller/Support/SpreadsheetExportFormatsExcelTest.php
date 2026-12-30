<?php

/**
 * The Excel export is written through PhpSpreadsheet's php://output writer and served as an xlsx download.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ExportServiceLookup;
use OCA\OpenRegister\Controller\Support\ObjectExport;
use OCA\OpenRegister\Controller\Support\ObjectExportBookkeeping;
use OCA\OpenRegister\Controller\Support\SpreadsheetExportFormats;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\SpreadsheetExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Proves the scenario "Stream large Excel export".
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(SpreadsheetExportFormats::class)]
#[UsesClass(ObjectExport::class)]
#[UsesClass(ObjectExportBookkeeping::class)]
#[UsesClass(ExportServiceLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ExportRowCount::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ExportRunLog::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ServedExport::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectExportRequest::class)]
final class SpreadsheetExportFormatsExcelTest extends TestCase {

	/**
	 * The Excel export is the xlsx the writer saved, with the xlsx type and an attachment file name.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-stream-large-excel-export
	 *
	 * @return void
	 */
	public function testTheExcelExportIsTheWrittenWorkbookAsAnXlsxDownload(): void {
		$workbook = new Spreadsheet();
		$workbook->getActiveSheet()->fromArray([['title', 'status'], ['Melding 1', 'open'], ['Melding 2', 'closed']]);

		$exporter = $this->createMock(SpreadsheetExporterInterface::class);
		$exporter->expects($this->once())->method('exportToExcel')->willReturn($workbook);

		// No audit recorder: the export is still served, which is what this scenario is about.
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no recorder'));
		$books = new ObjectExportBookkeeping(
			lookup: new ExportServiceLookup(container: $container, logger: $this->createMock(LoggerInterface::class))
		);

		$formats = new SpreadsheetExportFormats(exporter: $exporter, books: $books);
		$export  = new ObjectExport(register: new Register(), schema: new Schema(), filters: [], filenameBase: 'meldingen');

		$response = $formats->excel(export: $export, request: new ObjectExportRequest());

		$headers = $response->getHeaders();
		$this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $headers['Content-Type']);
		$this->assertStringContainsString('attachment', $headers['Content-Disposition']);
		$this->assertStringContainsString('meldingen.xlsx', $headers['Content-Disposition']);

		// The body is the xlsx zip the writer saved to php://output, and it reads back to the exported rows.
		$content = $response->render();
		$this->assertStringStartsWith("PK\x03\x04", $content);
		$file = tempnam(sys_get_temp_dir(), 'xlsx');
		file_put_contents($file, $content);
		try {
			$rows = (new XlsxReader())->load($file)->getActiveSheet()->toArray();
		} finally {
			unlink($file);
		}

		$this->assertSame([['title', 'status'], ['Melding 1', 'open'], ['Melding 2', 'closed']], $rows);
	}//end testTheExcelExportIsTheWrittenWorkbookAsAnXlsxDownload()
}//end class
