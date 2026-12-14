<?php

/**
 * Tail test for RecordImportController: an import or dry run without a file is refused 400.
 *
 * The register and schema resolve, but no record file was uploaded: the
 * import answers 400 naming the expected field, and nothing is imported.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\RecordImportController;
use OCA\OpenRegister\Controller\Support\RecordImportTargets;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper;
use OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport;
use OCA\OpenRegister\Service\Import\RecordImport\ImportProgress;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportService;
use OCP\ICacheFactory;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(RecordImportController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportTargets::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportReading::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\ImportProgress::class)]
#[UsesClass(ColumnMapper::class)]
#[UsesClass(RecordFileReader::class)]
final class RecordImportControllerTailTest extends TestCase {

	public function testAnImportWithoutAnUploadedFileIsRefused400(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->with('file')->willReturn(null);
		$importer = $this->createMock(RecordImportService::class);
		$importer->expects($this->never())->method('import');

		$controller = new RecordImportController(
			'openregister',
			$request,
			new \OCA\OpenRegister\Controller\Support\RecordImportControllerServices(
				new RecordImportTargets(registers: $registers, schemas: $schemas),
				new \OCA\OpenRegister\Controller\Support\RecordImportReading(new RecordFileReader(), new ColumnMapper()),
				new \OCA\OpenRegister\Controller\Support\RecordImportOutcome($importer, new FailedRowExport(new RecordFileReader()), new ImportProgress($this->createMock(ICacheFactory::class))),
				$this->createMock(IUserSession::class)
			)
		);

		foreach (['import', 'dryRun'] as $action) {
			$response = $controller->$action('5', '7');
			$this->assertSame(400, $response->getStatus(), $action);
			$this->assertSame('Upload the record file as "file".', $response->getData()['error'], $action);
		}
	}
}
