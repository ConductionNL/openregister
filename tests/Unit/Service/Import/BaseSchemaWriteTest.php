<?php

/**
 * Unit tests for BaseSchemaWrite.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Service\Import\BaseSchemaWrite;
use PHPUnit\Framework\TestCase;

/**
 * A confirmed base proposal is written as one register and its schemas, each with a source row id.
 *
 * @covers \OCA\OpenRegister\Service\Import\BaseSchemaWrite
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
class BaseSchemaWriteTest extends TestCase {

	/**
	 * The proposal of a base with two tables.
	 *
	 * @return array<string, mixed>
	 */
	private static function proposal(): array {
		return [
			'register' => ['title' => 'Projects', 'slug' => 'projects', 'source' => 'baserow'],
			'schemas'  => [
				'Projects' => ['title' => 'Project', 'slug' => 'project', 'properties' => ['name' => ['type' => 'string']]],
				'Tasks'    => ['title' => 'Task', 'slug' => 'task', 'properties' => ['project' => ['$ref' => 'project']]],
			],
		];
	}//end proposal()

	/**
	 * A written schema with an id and a slug.
	 *
	 * @param int    $id   The id.
	 * @param string $slug The slug.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	/**
	 * The writer over a transfer that answers with the given result and records the document it got.
	 *
	 * @param array<string, mixed>      $result   What the configuration import answers.
	 * @param array<string, mixed>|null $document Receives the document the import got.
	 * @param array<string, mixed>|null $tracking Receives the configuration the writer created.
	 *
	 * @return BaseSchemaWrite
	 */
	private function writer(array $result, ?array &$document=null, ?array &$tracking=null): BaseSchemaWrite {
		$transfer = $this->createMock(ConfigurationTransferInterface::class);
		$transfer->expects($this->once())->method('importFromJson')->willReturnCallback(
			static function (array $data, ?Configuration $configuration, ?string $owner, ?string $appId, ?string $version, bool $force) use (&$document, $result): array {
				self::assertInstanceOf(Configuration::class, $configuration);
				self::assertTrue($force);
				$document = $data;
				return $result;
			}
		);
		$configurations = $this->createMock(ConfigurationMapperInterface::class);
		$configurations->method('createFromArray')->willReturnCallback(
			static function (array $data) use (&$tracking): Configuration {
				$tracking = $data;
				return new Configuration();
			}
		);

		return new BaseSchemaWrite(transfer: $transfer, configurations: $configurations);
	}//end writer()

	/**
	 * The register id and the schema id of each table come back, and every schema carries a source row id.
	 *
	 * @return void
	 */
	public function testTheRegisterAndEachTablesSchemaAreWrittenWithASourceRowId(): void {
		$register = new Register();
		$register->setId(3);
		$document = null;
		$tracking = null;
		$writer   = $this->writer(['registers' => [$register], 'schemas' => [self::schema(11, 'task'), self::schema(10, 'project')]], $document, $tracking);

		$this->assertSame([3, ['Projects' => 10, 'Tasks' => 11]], $writer->write(proposal: self::proposal()));
		$this->assertSame(['project', 'task'], $document['components']['registers']['projects']['schemas']);
		$this->assertSame('string', $document['components']['schemas']['task']['properties']['sourceRowId']['type']);
		$this->assertSame('The row id in baserow.', $document['components']['schemas']['project']['properties']['sourceRowId']['description']);
		$this->assertSame('project', $document['components']['schemas']['task']['properties']['project']['$ref']);
		$this->assertSame('Imported from a baserow base.', $tracking['description']);
		$this->assertSame('Projects', $tracking['title']);
	}//end testTheRegisterAndEachTablesSchemaAreWrittenWithASourceRowId()

	/**
	 * An import that wrote no register fails, naming the register.
	 *
	 * @return void
	 */
	public function testAnImportWithoutARegisterFails(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The register "projects" could not be created.');

		$this->writer(['registers' => [], 'schemas' => []])->write(proposal: self::proposal());
	}//end testAnImportWithoutARegisterFails()

	/**
	 * An import that misses a proposed schema fails, naming the schema and its table.
	 *
	 * @return void
	 */
	public function testAnImportThatMissesASchemaFails(): void {
		$register = new Register();
		$register->setId(3);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The schema "task" for table "Tasks" could not be created.');

		$this->writer(['registers' => [$register], 'schemas' => [self::schema(10, 'project')]])->write(proposal: self::proposal());
	}//end testAnImportThatMissesASchemaFails()
}//end class
