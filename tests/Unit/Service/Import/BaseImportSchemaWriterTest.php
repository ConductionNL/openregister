<?php

/**
 * BaseImportSchemaWriterTest: a confirmed base proposal written as a register and its schemas.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use OCA\OpenRegister\Service\Import\BaseImportSchemaWriter;
use OCA\OpenRegister\Service\Import\BaseImportWriters;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(BaseImportSchemaWriter::class)]
#[UsesClass(Configuration::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(BaseImportWriters::class)]
final class BaseImportSchemaWriterTest extends TestCase {
	/**
	 * @return array<string, mixed>
	 */
	private function proposal(): array {
		return [
			'register' => ['title' => 'Base', 'slug' => 'base', 'source' => 'baserow'],
			'schemas'  => ['people' => ['title' => 'People', 'slug' => 'people', 'properties' => ['name' => ['type' => 'string']]]],
		];
	}//end proposal()

	private function writer(ConfigurationTransferInterface $transfer, ConfigurationMapperInterface $configurations): BaseImportSchemaWriter {
		return new BaseImportSchemaWriter(
			writers: new BaseImportWriters(
				transfer: $transfer,
				configurations: $configurations,
				previews: $this->createMock(ImportPreviewServiceInterface::class),
				rows: $this->createMock(ImportPreviewRowMapperInterface::class)
			)
		);
	}//end writer()

	public function testTheRegisterAndSchemasAreWrittenWithASourceRowIdAndTheirIdsReturned(): void {
		$register = new Register();
		$register->setId(11);
		$schema = new Schema();
		$schema->setId(22);
		$schema->setSlug('people');
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new Configuration());
		$data = [];
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturnCallback(
			static function (array $document) use (&$data, $register, $schema): array {
				$data = $document;
				return ['registers' => [$register], 'schemas' => [$schema]];
			}
		);

		$result = $this->writer($transfer, $configurations)->writeSchemas(proposal: $this->proposal());

		$this->assertSame([11, ['people' => 22]], $result);
		$this->assertArrayHasKey(BaseImportRun::SOURCE_ID, $data['components']['schemas']['people']['properties']);
		$this->assertSame(['people'], $data['components']['registers']['base']['schemas']);
	}//end testTheRegisterAndSchemasAreWrittenWithASourceRowIdAndTheirIdsReturned()

	public function testARegisterThatWasNotCreatedIsRefused(): void {
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new Configuration());
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturn(['registers' => [], 'schemas' => []]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('could not be created');
		$this->writer($transfer, $configurations)->writeSchemas(proposal: $this->proposal());
	}//end testARegisterThatWasNotCreatedIsRefused()

	public function testASchemaThatWasNotWrittenIsRefused(): void {
		$register = new Register();
		$register->setId(11);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturn(new Configuration());
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->method('importFromJson')->willReturn(['registers' => [$register], 'schemas' => []]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('for table "people"');
		$this->writer($transfer, $configurations)->writeSchemas(proposal: $this->proposal());
	}//end testASchemaThatWasNotWrittenIsRefused()
}//end class
