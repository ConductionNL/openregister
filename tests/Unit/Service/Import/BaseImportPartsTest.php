<?php

/**
 * BaseImportParts builds the three collaborators of a base import from its services and extras.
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

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportExtras;
use OCA\OpenRegister\Service\Import\BaseImportParts;
use OCA\OpenRegister\Service\Import\BaseImportPlanner;
use OCA\OpenRegister\Service\Import\BaseImportPostSteps;
use OCA\OpenRegister\Service\Import\BaseImportRunServices;
use OCA\OpenRegister\Service\Import\BaseImportViews;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\BaserowBaseReader;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSchemaWriter;
use OCA\OpenRegister\Service\Import\BaseSetReader;
use OCA\OpenRegister\Service\Import\BaseTableImporter;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseImportParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportExtras::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPlanner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportRunServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSchemaProposer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSetReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaserowBaseReader::class)]
final class BaseImportPartsTest extends TestCase {

	private function services(): BaseImportRunServices {
		return new BaseImportRunServices(
			records: new InMemoryRunRecords(),
			jobList: $this->createMock(IJobList::class),
			planner: new BaseImportPlanner(reader: new BaseSetReader(new BaserowBaseReader()), proposer: new BaseSchemaProposer()),
			writers: new BaseImportWriters(
				transfer: $this->createMock(ConfigurationTransferInterface::class),
				configurations: $this->createMock(ConfigurationMapperInterface::class),
				previews: $this->createMock(ImportPreviewServiceInterface::class),
				rows: $this->createMock(ImportPreviewRowMapperInterface::class)
			)
		);
	}

	public function testWithoutExtrasThePartsAreBuiltWithoutViewsHistoryOrFiles(): void {
		$parts = new BaseImportParts(services: $this->services());

		self::assertInstanceOf(BaseSchemaWriter::class, $parts->schemaWriter);
		self::assertInstanceOf(BaseTableImporter::class, $parts->tableImporter);
		self::assertNull((new ReflectionProperty(BaseImportPostSteps::class, 'views'))->getValue($parts->postSteps));
		self::assertNull((new ReflectionProperty(BaseImportPostSteps::class, 'history'))->getValue($parts->postSteps));
		self::assertNull((new ReflectionProperty(BaseTableImporter::class, 'files'))->getValue($parts->tableImporter));
	}

	public function testTheExtrasReachThePostSteps(): void {
		$views = $this->createMock(BaseImportViews::class);
		$parts = new BaseImportParts(services: $this->services(), extras: new BaseImportExtras(views: $views));

		self::assertSame($views, (new ReflectionProperty(BaseImportPostSteps::class, 'views'))->getValue($parts->postSteps));
	}
}//end class
