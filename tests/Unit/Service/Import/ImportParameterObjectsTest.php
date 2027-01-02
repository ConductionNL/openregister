<?php

/**
 * The parameter objects the import constructors take carry their values into the classes that take them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseColumnLink;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportTarget;
use OCA\OpenRegister\Service\Import\BaseImportWriteMode;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\ImportPreviewMatching;
use OCA\OpenRegister\Service\Import\ImportSavedMappings;
use OCA\OpenRegister\Service\Import\InstanceSetConfigurationPorts;
use OCA\OpenRegister\Service\Import\RecordImport\ConfirmedMapping;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFile;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportRequest;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportTarget;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupInterface;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each object hands its values on unchanged, and an absent link keeps BaseColumn's old defaults.
 */
#[CoversClass(BaseColumnLink::class)]
#[CoversClass(BaseImportTarget::class)]
#[CoversClass(BaseImportWriteMode::class)]
#[CoversClass(ImportSavedMappings::class)]
#[CoversClass(InstanceSetConfigurationPorts::class)]
#[CoversClass(RecordFile::class)]
#[CoversClass(RecordImportTarget::class)]
#[UsesClass(BaseColumn::class)]
#[UsesClass(BaseImportPass::class)]
#[UsesClass(BaseSet::class)]
#[UsesClass(ImportPreviewMatching::class)]
#[UsesClass(RecordImportRequest::class)]
final class ImportParameterObjectsTest extends TestCase {

	public function testALinkColumnTakesItsTableAndCardinalityFromTheLink(): void {
		$single = new BaseColumn('Klant', BaseColumn::TYPE_LINK, new BaseColumnLink('klanten', false));
		$many   = new BaseColumn('Taken', BaseColumn::TYPE_LINK, new BaseColumnLink('taken'));

		$this->assertSame('klanten', $single->linkTable);
		$this->assertFalse($single->multiple);
		$this->assertTrue($single->isLink());
		$this->assertSame('taken', $many->linkTable);
		$this->assertTrue($many->multiple);
	}

	public function testAColumnWithoutALinkKeepsTheOldDefaults(): void {
		$column = new BaseColumn('Naam', BaseColumn::TYPE_STRING, primary: true);

		$this->assertNull($column->linkTable);
		$this->assertTrue($column->multiple);
		$this->assertTrue($column->primary);
		$this->assertFalse($column->isLink());
	}

	public function testALinkWithoutATableIsNoLink(): void {
		$column = new BaseColumn('Los', BaseColumn::TYPE_LINK, new BaseColumnLink(null));

		$this->assertNull($column->linkTable);
		$this->assertFalse($column->isLink());
	}

	public function testThePassReadsItsTargetAndWriteMode(): void {
		$user = $this->createMock(IUser::class);
		$pass = new BaseImportPass(
			new BaseSet('crm', 'airtable', []),
			['schemas' => []],
			new BaseImportTarget(7, ['Klanten' => 11]),
			new BaseImportWriteMode('skip', $user)
		);

		$this->assertSame(7, $pass->registerId);
		$this->assertSame(['Klanten' => 11], $pass->schemaIds);
		$this->assertSame('skip', $pass->policy);
		$this->assertSame($user, $pass->user);
	}

	public function testTheRecordRequestReadsItsFileAndTarget(): void {
		$register = new Register();
		$schema   = new Schema();
		$mapping  = new ConfirmedMapping([], [], null);
		$request  = new RecordImportRequest(new RecordFile('/tmp/a.csv', 'csv'), new RecordImportTarget($register, $schema), $mapping, 'key-9');

		$this->assertSame('/tmp/a.csv', $request->path);
		$this->assertSame('csv', $request->format);
		$this->assertSame($register, $request->register);
		$this->assertSame($schema, $request->schema);
		$this->assertSame($mapping, $request->mapping);
		$this->assertSame('key-9', $request->progressKey);
	}

	public function testThePreviewMatchingReadsItsSavedMappings(): void {
		$engine   = $this->createMock(MappingEngine::class);
		$packs    = $this->createMock(MigrationPackService::class);
		$matching = new ImportPreviewMatching(
			$this->createMock(MatchLookupInterface::class),
			new ImportSavedMappings($engine, $packs),
			$this->createMock(ImportService::class)
		);

		$this->assertSame($engine, $matching->mappingEngine);
		$this->assertSame($packs, $matching->packService);
		$this->assertNull($matching->provenance);
	}

	public function testTheConfigurationPortsHoldBoth(): void {
		$transfer       = $this->createMock(ConfigurationTransferInterface::class);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$ports          = new InstanceSetConfigurationPorts($transfer, $configurations);

		$this->assertSame($transfer, $ports->transfer);
		$this->assertSame($configurations, $ports->configurations);
	}
}
