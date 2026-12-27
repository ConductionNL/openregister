<?php

/**
 * BaseImportPassStarterTest: the staged base is read and the pass started.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportPassStarter;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportSchemaWriter;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\BaseStagedImport;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCA\OpenRegister\Db\Configuration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(BaseImportPassStarter::class)]
#[UsesClass(Configuration::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(BaseImportPlanner::class)]
#[UsesClass(BaseImportSchemaWriter::class)]
#[UsesClass(BaseImportWriters::class)]
#[UsesClass(BaseSchemaProposer::class)]
#[UsesClass(BaseSet::class)]
#[UsesClass(BaseSetReader::class)]
#[UsesClass(BaseStagedImport::class)]
#[UsesClass(BaseTable::class)]
#[UsesClass(BaserowBaseReader::class)]
final class BaseImportPassStarterTest extends TestCase {
	private const FIXTURE = __DIR__.'/../../../Fixtures/import/baserow-projecten-taken.json';

	private function writer(): BaseImportSchemaWriter {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			static function (array $data): array {
				$register = new Register();
				$register->setId(3);
				$schemas = [];
				foreach (array_keys($data['components']['schemas']) as $index => $slug) {
					$schema = new Schema();
					$schema->setId(10 + $index);
					$schema->setSlug($slug);
					$schemas[] = $schema;
				}

				return ['registers' => [$register], 'schemas' => $schemas];
			}
		);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new \OCA\OpenRegister\Db\Configuration());

		return new BaseImportSchemaWriter(
			writers: new BaseImportWriters(
				transfer: $transfer,
				configurations: $configurations,
				previews: $this->createMock(ImportPreviewServiceInterface::class),
				rows: $this->createMock(ImportPreviewRowMapperInterface::class)
			)
		);
	}//end writer()

	private function realPlanner(): BaseImportPlanner {
		return new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer());
	}//end realPlanner()

	public function testATrialExportIsCutToTheTrialRowsPerTable(): void {
		$rows = [];
		for ($index = 1; $index <= BaseImportRun::TRIAL_ROWS + 50; $index++) {
			$rows[$index] = ['id' => $index];
		}

		$set     = new BaseSet(name: 'Base', source: 'baserow', tables: [new BaseTable(name: 'People', columns: [], rows: $rows)]);
		$planner = $this->createMock(BaseImportPlanner::class);
		$planner->method('read')->willReturn($set);
		$starter = new BaseImportPassStarter(planner: $planner, schemaWriter: $this->writer());

		$trial = $starter->readExport(parameters: ['format' => 'baserow', 'trial' => true], path: '/x');
		$full  = $starter->readExport(parameters: ['format' => 'baserow'], path: '/x');

		$this->assertCount(BaseImportRun::TRIAL_ROWS, $trial->table(name: 'People')->rows);
		$this->assertCount(BaseImportRun::TRIAL_ROWS + 50, $full->table(name: 'People')->rows);
	}//end testATrialExportIsCutToTheTrialRowsPerTable()

	public function testThePassCarriesTheWrittenIdsTheOverridesAndTheDefaultPolicy(): void {
		$planner = $this->realPlanner();
		$set     = $planner->read(format: 'baserow', filePath: self::FIXTURE);
		$starter = new BaseImportPassStarter(planner: $planner, schemaWriter: $this->writer());
		$first   = array_key_first($planner->proposer()->propose(set: $set)['schemas']);

		$staged = new BaseStagedImport(
			job: ['id' => 1, 'parameters' => ['overrides' => ['register' => ['title' => 'Mijn base'], 'schemas' => [$first => ['title' => 'Eerste']]]]],
			path: self::FIXTURE,
			user: null
		);
		$pass = $starter->newPass(set: $set, staged: $staged);

		$this->assertSame(3, $pass->registerId);
		$this->assertSame('upsert', $pass->policy);
		$this->assertSame('Mijn base', $pass->proposal['register']['title']);
		$this->assertSame('Eerste', $pass->proposal['schemas'][$first]['title']);
		$this->assertSame($set, $pass->set);
		$this->assertArrayHasKey($first, $pass->schemaIds);
	}//end testThePassCarriesTheWrittenIdsTheOverridesAndTheDefaultPolicy()

	public function testAPolicyOnTheJobIsKept(): void {
		$planner = $this->realPlanner();
		$set     = $planner->read(format: 'baserow', filePath: self::FIXTURE);
		$starter = new BaseImportPassStarter(planner: $planner, schemaWriter: $this->writer());

		$pass = $starter->newPass(
			set: $set,
			staged: new BaseStagedImport(job: ['id' => 1, 'parameters' => ['policy' => 'skip']], path: self::FIXTURE, user: null)
		);

		$this->assertSame('skip', $pass->policy);
	}//end testAPolicyOnTheJobIsKept()
}//end class
