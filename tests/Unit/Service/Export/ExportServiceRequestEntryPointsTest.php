<?php

/**
 * ExportService's ExportRequest entry points, called directly: spreadsheet, CSV, TSV and the import template.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Export\ExportServiceAccess;
use OCA\OpenRegister\Service\Export\ExportServiceReaders;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * One schema writes one sheet (or one CSV/TSV); a register alone writes a sheet per schema and is refused as CSV/TSV;
 * a template is the header row only and reads no object.
 */
final class ExportServiceRequestEntryPointsTest extends TestCase {

	/**
	 * The object reads.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The register reads, for a register's schemas.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registers;

	/**
	 * The service under test.
	 *
	 * @var ExportService
	 */
	private ExportService $service;

	/**
	 * A service whose every property is readable.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectService::class);
		$this->registers = $this->createMock(RegisterMapper::class);
		$rbac            = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);

		$this->service = new ExportService(
			new ExportServiceReaders(
				$this->registers,
				$this->objects,
				$this->createMock(CacheHandler::class)
			),
			new ExportServiceAccess(
				$this->createMock(IGroupManager::class),
				$rbac,
				(new \ReflectionClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class))->newInstanceWithoutConstructor()
			)
		);
	}//end setUp()

	/**
	 * A schema with a title and an amount.
	 *
	 * @param string $slug The slug, which names its sheet.
	 *
	 * @return Schema The schema.
	 */
	private function schema(string $slug): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setProperties(['title' => ['type' => 'string'], 'amount' => ['type' => 'integer']]);

		return $schema;
	}//end schema()

	/**
	 * One stored object.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setObject(['title' => 'Alpha', 'amount' => 3]);

		return $object;
	}//end object()

	/**
	 * A register with the given id.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(4);

		return $register;
	}//end register()

	/**
	 * One schema becomes one sheet named for it, with the header row and a row per object.
	 *
	 * @return void
	 */
	public function testOneSchemaIsOneSheet(): void {
		$this->objects->method('searchObjects')->willReturn([$this->object()]);

		$spreadsheet = $this->service->spreadsheetFor(new ExportRequest(schema: $this->schema(slug: 'cases')));

		$this->assertSame(['cases'], $spreadsheet->getSheetNames());
		$rows   = $spreadsheet->getSheet(0)->toArray();
		$header = $rows[0];
		$this->assertSame('id', $header[0]);
		$this->assertSame('Alpha', $rows[1][array_search('title', $header, true)]);
		$this->assertSame('uuid-1', $rows[1][0]);
	}//end testOneSchemaIsOneSheet()

	/**
	 * A register without a schema writes one sheet per schema of the register, in its order.
	 *
	 * @return void
	 */
	public function testARegisterAloneIsASheetPerSchema(): void {
		$this->registers->expects($this->once())->method('getSchemasByRegisterId')->with(4)
			->willReturn([$this->schema(slug: 'cases'), $this->schema(slug: 'decisions')]);
		$this->objects->method('searchObjects')->willReturn([]);

		$spreadsheet = $this->service->spreadsheetFor(new ExportRequest(register: $this->register()));

		$this->assertSame(['cases', 'decisions'], $spreadsheet->getSheetNames());
	}//end testARegisterAloneIsASheetPerSchema()

	/**
	 * CSV and TSV hold one schema: a register alone is refused before anything is read.
	 *
	 * @return void
	 */
	public function testCsvAndTsvRefuseARegisterAlone(): void {
		$this->registers->expects($this->never())->method('getSchemasByRegisterId');
		$this->objects->expects($this->never())->method('searchObjects');

		foreach (['csvFor' => 'CSV', 'tsvFor' => 'TSV'] as $method => $format) {
			try {
				$this->service->$method(new ExportRequest(register: $this->register()));
				$this->fail($method . ' accepted a register without a schema');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('Cannot export multiple schemas to ' . $format . ' format.', $e->getMessage());
			}
		}
	}//end testCsvAndTsvRefuseARegisterAlone()

	/**
	 * CSV is comma separated without a byte-order mark; TSV is tab separated and starts with one.
	 *
	 * @return void
	 */
	public function testCsvIsCommaSeparatedAndTsvTabSeparatedWithABom(): void {
		$this->objects->method('searchObjects')->willReturn([$this->object()]);
		$request = new ExportRequest(schema: $this->schema(slug: 'cases'));

		$csv = $this->service->csvFor($request);
		$tsv = $this->service->tsvFor($request);

		$this->assertStringStartsWith('"id","title","amount"', $csv);
		$this->assertStringContainsString('"uuid-1","Alpha","3"', $csv);
		$this->assertStringStartsWith("\xEF\xBB\xBF" . "\"id\"\t\"title\"\t\"amount\"", $tsv);
		$this->assertStringContainsString("\"uuid-1\"\t\"Alpha\"\t\"3\"", $tsv);
	}//end testCsvIsCommaSeparatedAndTsvTabSeparatedWithABom()

	/**
	 * The template is the header row of the schema's sheet only, and reads no object.
	 *
	 * @return void
	 */
	public function testTheTemplateIsTheHeaderRowOnly(): void {
		$this->objects->expects($this->never())->method('searchObjects');
		$request = new ExportRequest(schema: $this->schema(slug: 'cases'));

		$spreadsheet = $this->service->templateSpreadsheetFor($request);
		$csv         = $this->service->templateCsvFor($request);

		$this->assertSame(['cases'], $spreadsheet->getSheetNames());
		$this->assertSame(1, $spreadsheet->getSheet(0)->getHighestRow());
		$this->assertSame(['id', 'title', 'amount'], array_slice($spreadsheet->getSheet(0)->toArray()[0], 0, 3));
		$this->assertStringStartsWith("\xEF\xBB\xBF" . '"id","title","amount"', $csv);
		$this->assertSame(1, substr_count(rtrim($csv, "\n"), "\n") + 1, 'one line: the header');
	}//end testTheTemplateIsTheHeaderRowOnly()
}//end class
