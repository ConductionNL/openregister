<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The property columns one object writes: only the schema's properties the data
 * carries, under their sanitised column name, in their stored form; a property
 * named like a metadata column is not written and is warned about once.
 *
 *
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPropertyDate::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnprocessedUploads::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns::class)]
class MagicPropertyColumnsTest extends TestCase {

	/**
	 * A schema with the given id and properties.
	 *
	 * @param int                                 $id         The schema id; unique per test, the warning memo is static.
	 * @param array<string, array<string, mixed>> $properties The properties.
	 *
	 * @return Schema
	 */
	private function schema(int $id, array $properties): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setProperties($properties);

		return $schema;
	}//end schema()

	/**
	 * The columns writer with a quiet container and the given logger.
	 *
	 * @param LoggerInterface|null $logger The logger, or a mock that expects nothing.
	 *
	 * @return MagicPropertyColumns
	 */
	private function columns(?LoggerInterface $logger=null): MagicPropertyColumns {
		$normalizer = $this->createMock(type: DateTimeNormalizerInterface::class);
		$normalizer->method('formatDateForDatabase')->willReturnCallback(static fn (mixed $value): string => 'date:'.$value);
		$normalizer->method('formatForDatabase')->willReturnCallback(static fn (mixed $value): string => 'moment:'.$value);

		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with(DateTimeNormalizerInterface::class)->willReturn($normalizer);

		return new MagicPropertyColumns(
			container: $container,
			logger: ($logger ?? $this->createMock(type: LoggerInterface::class))
		);
	}//end columns()

	/**
	 * Only the schema's properties that the data carries are written, under their snake_case column name.
	 *
	 * @return void
	 */
	public function testOnlyCarriedSchemaPropertiesAreWrittenUnderTheirColumnName(): void {
		$schema = $this->schema(
			id: 9101,
			properties: ['firstName' => ['type' => 'string'], 'zip-code' => ['type' => 'string'], 'missing' => ['type' => 'string']]
		);

		$this->assertSame(
			expected: ['first_name' => 'Ada', 'zip_code' => '1234AB'],
			actual: $this->columns()->forObject(data: ['firstName' => 'Ada', 'zip-code' => '1234AB', 'notInSchema' => 'x'], schema: $schema)
		);
	}//end testOnlyCarriedSchemaPropertiesAreWrittenUnderTheirColumnName()

	/**
	 * A null value the data carries is still written.
	 *
	 * @return void
	 */
	public function testACarriedNullIsWritten(): void {
		$schema = $this->schema(id: 9102, properties: ['note' => ['type' => 'string']]);

		$this->assertSame(expected: ['note' => null], actual: $this->columns()->forObject(data: ['note' => null], schema: $schema));
	}//end testACarriedNullIsWritten()

	/**
	 * A boolean is stored as an integer, arrays and objects as unescaped JSON, scalars as they are.
	 *
	 * @return void
	 */
	public function testValuesAreStoredInTheirColumnForm(): void {
		$schema = $this->schema(
			id: 9103,
			properties: [
				'active' => ['type' => 'boolean'],
				'closed' => ['type' => 'boolean'],
				'tags'   => ['type' => 'array'],
				'place'  => ['type' => 'object'],
				'count'  => ['type' => 'integer'],
			]
		);

		$this->assertSame(
			expected: [
				'active' => 1,
				'closed' => 0,
				'tags'   => '["één","twee"]',
				'place'  => '{"city":"Zoetermeer"}',
				'count'  => 7,
			],
			actual: $this->columns()->forObject(
				data: ['active' => true, 'closed' => false, 'tags' => ['één', 'twee'], 'place' => (object) ['city' => 'Zoetermeer'], 'count' => 7],
				schema: $schema
			)
		);
	}//end testValuesAreStoredInTheirColumnForm()

	/**
	 * A date or date-time property is stored through the date normaliser; other formats are left alone.
	 *
	 * @return void
	 */
	public function testDatePropertiesGoThroughTheNormaliser(): void {
		$schema = $this->schema(
			id: 9104,
			properties: [
				'due'     => ['type' => 'string', 'format' => 'date'],
				'started' => ['type' => 'string', 'format' => 'date-time'],
				'mail'    => ['type' => 'string', 'format' => 'email'],
			]
		);

		$this->assertSame(
			expected: ['due' => 'date:2027-01-05', 'started' => 'moment:2027-01-05T10:00:00Z', 'mail' => 'a@b.nl'],
			actual: $this->columns()->forObject(
				data: ['due' => '2027-01-05', 'started' => '2027-01-05T10:00:00Z', 'mail' => 'a@b.nl'],
				schema: $schema
			)
		);
	}//end testDatePropertiesGoThroughTheNormaliser()

	/**
	 * A data URL in a file property is not stored as the column value.
	 *
	 * @return void
	 */
	public function testAnUnprocessedUploadIsNotStored(): void {
		$schema = $this->schema(id: 9105, properties: ['scan' => ['type' => 'file']]);

		$this->assertSame(
			expected: ['scan' => null],
			actual: $this->columns()->forObject(data: ['scan' => 'data:text/plain;base64,aGFsbG8='], schema: $schema)
		);
	}//end testAnUnprocessedUploadIsNotStored()

	/**
	 * A property named like a metadata column is not written, and the warning is logged once per schema and property.
	 *
	 * @return void
	 */
	public function testAMetadataNamedPropertyIsSkippedAndWarnedAboutOnce(): void {
		$schema = $this->schema(id: 9106, properties: ['_uuid' => ['type' => 'string'], 'title' => ['type' => 'string']]);

		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'named like a metadata column'),
			['propertyName' => '_uuid', 'schema' => 9106]
		);

		$columns = $this->columns(logger: $logger);
		$data    = ['_uuid' => 'forged', 'title' => 'Kept'];

		$this->assertSame(expected: ['title' => 'Kept'], actual: $columns->forObject(data: $data, schema: $schema));
		$this->assertSame(expected: ['title' => 'Kept'], actual: $columns->forObject(data: $data, schema: $schema));
	}//end testAMetadataNamedPropertyIsSkippedAndWarnedAboutOnce()
}//end class
