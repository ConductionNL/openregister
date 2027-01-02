<?php

/**
 * A string property holding JSON text reads back as that string.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator;
use OCA\OpenRegister\Db\MagicMapper\PropertyReadTypeTrait;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteCompare;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A declared string comes back byte-exact; array, object, untyped and translatable properties keep their decoding.
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */
class StringPropertyReadbackTest extends TestCase {
	private const HISTORY = '[{"status":"Done","at":"2026-12-01T10:00:00+00:00"}]';

	public function testAStringPropertyWithJsonTextReadsBackByteExact(): void {
		$object = $this->readBack(row: $this->storedRow());

		self::assertSame(self::HISTORY, $object['statusHistory']);
	}//end testAStringPropertyWithJsonTextReadsBackByteExact()

	public function testArrayUntypedAndTranslatablePropertiesStillDecode(): void {
		$object = $this->readBack(row: $this->storedRow());

		self::assertSame(['a', 'b'], $object['tags']);
		self::assertSame(['k' => 'v'], $object['legacy']);
		self::assertSame(['nl' => 'Titel'], $object['title']);
	}//end testArrayUntypedAndTranslatablePropertiesStillDecode()

	public function testTheSameWriteTwiceComparesUnchanged(): void {
		$stored = $this->readBack(row: $this->storedRow());
		$fields = ['statusHistory' => self::HISTORY, 'tags' => ['a', 'b']];

		self::assertSame(ObjectWriteCompare::UNCHANGED, (new ObjectWriteCompare())->change(stored: $stored, fields: $fields));
	}//end testTheSameWriteTwiceComparesUnchanged()

	public function testTheReadTypeOfADefinition(): void {
		$reader = new class {
			use PropertyReadTypeTrait;

			public function of(mixed $definition): mixed {
				return $this->propertyReadType(definition: $definition);
			}
		};

		self::assertSame('string', $reader->of(definition: ['type' => 'string']));
		self::assertSame('array', $reader->of(definition: ['type' => 'array']));
		self::assertSame(SchemaTypeConverterInterface::UNTYPED, $reader->of(definition: []));
		self::assertSame(SchemaTypeConverterInterface::UNTYPED, $reader->of(definition: ['title' => 'LTS']));
		self::assertSame(SchemaTypeConverterInterface::DECODED_STRING, $reader->of(definition: ['format' => 'date']));
		self::assertSame(SchemaTypeConverterInterface::DECODED_STRING, $reader->of(definition: 'x'));
		self::assertSame(
			SchemaTypeConverterInterface::DECODED_STRING,
			$reader->of(definition: ['type' => 'string', 'translatable' => true])
		);
	}//end testTheReadTypeOfADefinition()

	/**
	 * A magic-table row as the write path stored it.
	 *
	 * @return array<string, mixed>
	 */
	private function storedRow(): array {
		return [
			'_uuid'          => 'a1b2c3d4-0000-4000-8000-000000000001',
			'status_history' => self::HISTORY,
			'tags'           => '["a","b"]',
			'legacy'         => '{"k":"v"}',
			'title'          => '{"nl":"Titel"}',
		];
	}//end storedRow()

	/**
	 * The object data a row hydrates to.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed>
	 */
	private function readBack(array $row): array {
		$schema = new Schema();
		$schema->setProperties([
			'statusHistory' => ['type' => 'string'],
			'tags'          => ['type' => 'array'],
			'legacy'        => [],
			'title'         => ['type' => 'string', 'translatable' => true],
		]);
		$hydrator = new MagicRowHydrator(
			$this->createMock(LoggerInterface::class),
			$this->createMock(DateTimeNormalizerInterface::class),
			new SchemaTypeConverter()
		);

		return $hydrator->toObjectEntity(row: $row, table: new RegisterSchema(new Register(), $schema))->getObject();
	}//end readBack()
}//end class
