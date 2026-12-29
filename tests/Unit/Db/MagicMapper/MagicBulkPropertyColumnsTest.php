<?php

/**
 * MagicBulkPropertyColumnsTest: the property columns of a bulk-prepared magic-table row.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
 */
#[CoversClass(MagicBulkPropertyColumns::class)]
#[UsesClass(MagicMetadataColumn::class)]
#[UsesClass(Schema::class)]
final class MagicBulkPropertyColumnsTest extends TestCase {

	/**
	 * The columns of one payload, with a normaliser that marks which format it was asked for.
	 *
	 * @param array<string, mixed> $object     The payload.
	 * @param array<string, mixed> $properties The schema properties.
	 *
	 * @return array<string, mixed>
	 */
	private static function columnsOf(array $object, array $properties): array {
		$normalizer = new class implements DateTimeNormalizerInterface {
			public function normalize(mixed $value, ?\DateTimeZone $assumeTimezone = null): ?DateTimeImmutable {
				return null;
			}

			public function formatForDatabase(mixed $value): ?string {
				return 'date-time:'.self::label(value: $value);
			}

			public function formatDateForDatabase(mixed $value): ?string {
				return 'date:'.self::label(value: $value);
			}

			public function formatDatabaseValueForIso8601(mixed $value): ?string {
				return null;
			}

			private static function label(mixed $value): string {
				if (is_string($value) === true) {
					return $value;
				}

				return 'object';
			}
		};

		$schema = new Schema();
		$schema->setProperties($properties);

		return (new MagicBulkPropertyColumns(dateTimeNormalizer: $normalizer))->of(object: $object, schema: $schema);
	}

	public function testValuesAreStoredAsTheirColumnsExpect(): void {
		$columns = self::columnsOf(
			object: ['title' => 'Straat', 'empty' => '', 'count' => 3, 'tags' => ['één', 'twee'], 'none' => null],
			properties: [
				'title' => ['type' => 'string'],
				'empty' => ['type' => 'string'],
				'count' => ['type' => 'integer'],
				'tags'  => ['type' => 'array'],
				'none'  => ['type' => 'string'],
			]
		);

		$this->assertSame(
			['title' => 'Straat', 'empty' => null, 'count' => 3, 'tags' => '["één","twee"]', 'none' => null],
			$columns
		);
	}

	public function testDatesAreNormalisedByTheirFormat(): void {
		$columns = self::columnsOf(
			object: [
				'born'  => '2026-01-02',
				'seen'  => '2026-01-02T10:00:00+01:00',
				'when'  => new DateTimeImmutable('2026-01-02'),
				'plain' => '2026-01-02',
				'blank' => '',
			],
			properties: [
				'born'  => ['type' => 'string', 'format' => 'date'],
				'seen'  => ['type' => 'string', 'format' => 'date-time'],
				'when'  => ['type' => 'string', 'format' => 'date-time'],
				'plain' => ['type' => 'string'],
				'blank' => ['type' => 'string', 'format' => 'date'],
			]
		);

		$this->assertSame('date:2026-01-02', $columns['born']);
		$this->assertSame('date-time:2026-01-02T10:00:00+01:00', $columns['seen']);
		$this->assertSame('date-time:object', $columns['when']);
		$this->assertSame('2026-01-02', $columns['plain']);
		$this->assertNull($columns['blank']);
	}

	public function testPropertiesUnderObjectAreReadAndMetadataKeysAreSkipped(): void {
		$columns = self::columnsOf(
			object: ['@self' => ['id' => 'x'], 'object' => ['title' => 'A', '_owner' => 'mallory', '@self' => ['id' => 'y'], 'firstName' => 'B']],
			properties: ['title' => ['type' => 'string'], 'firstName' => ['type' => 'string']]
		);

		$this->assertSame(['title' => 'A', 'first_name' => 'B'], $columns);
	}
}
