<?php

/**
 * TablesEntityDescriptorsTest: Tables rows and columns read into plain descriptors, defensively.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use DateTimeImmutable;
use OCA\OpenRegister\Service\ObjectSource\TablesEntityDescriptors;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A host for the trait that exposes its two descriptors.
 */
final class TablesEntityDescriptorsHost {
	use TablesEntityDescriptors;

	/**
	 * The row descriptor.
	 *
	 * @param object $row The row entity.
	 *
	 * @return array<string, mixed>
	 */
	public function row(object $row): array {
		return $this->rowDescriptor(row: $row);
	}//end row()

	/**
	 * The column descriptor.
	 *
	 * @param object $column The column entity.
	 *
	 * @return array<string, mixed>
	 */
	public function column(object $column): array {
		return $this->columnDescriptor(column: $column);
	}//end column()
}//end class

/**
 * An entity whose getters answer from a map; a missing getter throws, like an absent method would.
 */
final class TablesFakeEntity {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $values Getter name to value; a Throwable value is thrown.
	 */
	public function __construct(private readonly array $values) {
	}//end __construct()

	/**
	 * Answer a getter.
	 *
	 * @param string            $name      The getter.
	 * @param array<int, mixed> $arguments Unused.
	 *
	 * @return mixed
	 *
	 * @throws RuntimeException When the getter is not in the map or its value is a Throwable.
	 */
	public function __call(string $name, array $arguments): mixed {
		if (array_key_exists($name, $this->values) === false) {
			throw new RuntimeException('no getter '.$name);
		}

		if ($this->values[$name] instanceof \Throwable) {
			throw $this->values[$name];
		}

		return $this->values[$name];
	}//end __call()
}//end class

#[CoversTrait(\OCA\OpenRegister\Service\ObjectSource\TablesEntityDescriptors::class)]
class TablesEntityDescriptorsTest extends TestCase {

	/**
	 * A full row reads every field; cells come from arrays or entities, and unreadable cells are dropped.
	 *
	 * @return void
	 */
	public function testRowDescriptorReadsFieldsAndCells(): void {
		$row = new TablesFakeEntity(
			[
				'getId' => '12',
				'getCreatedBy' => 'jan',
				'getCreatedAt' => new DateTimeImmutable('2026-12-01T10:00:00+01:00'),
				'getLastEditBy' => 7,
				'getLastEditAt' => '2026-12-02 09:00:00',
				'getData' => [
					['columnId' => '3', 'value' => 'Utrecht'],
					['value' => 'no column'],
					new TablesFakeEntity(['getColumnId' => 4, 'getValue' => ['a', 'b']]),
					new TablesFakeEntity(['getValue' => 'no column id']),
					['columnId' => 5],
					'loose scalar',
				],
			]
		);

		$descriptor = (new TablesEntityDescriptorsHost())->row($row);

		$this->assertSame(
			[
				'id' => 12,
				'createdBy' => 'jan',
				'createdAt' => '2026-12-01T10:00:00+01:00',
				'lastEditBy' => '7',
				'lastEditAt' => '2026-12-02 09:00:00',
				'cells' => [
					['columnId' => 3, 'value' => 'Utrecht'],
					['columnId' => 4, 'value' => ['a', 'b']],
					['columnId' => 5, 'value' => null],
				],
			],
			$descriptor
		);
	}//end testRowDescriptorReadsFieldsAndCells()

	/**
	 * A row whose getters are absent or throw reads as defaults rather than failing.
	 *
	 * @return void
	 */
	public function testRowDescriptorWithUnreadableGettersFallsBack(): void {
		$row = new TablesFakeEntity(
			[
				'getId' => ['not', 'scalar'],
				'getCreatedBy' => new RuntimeException('boom'),
				'getCreatedAt' => '',
				'getLastEditAt' => 12345,
				'getData' => 'not a list',
			]
		);

		$descriptor = (new TablesEntityDescriptorsHost())->row($row);

		$this->assertSame(
			['id' => 0, 'createdBy' => null, 'createdAt' => null, 'lastEditBy' => null, 'lastEditAt' => null, 'cells' => []],
			$descriptor
		);
	}//end testRowDescriptorWithUnreadableGettersFallsBack()

	/**
	 * A full column reads every field, numbers typed and selection options labelled.
	 *
	 * @return void
	 */
	public function testColumnDescriptorReadsEveryField(): void {
		$column = new TablesFakeEntity(
			[
				'getId' => 9,
				'getTitle' => 'Bedrag',
				'getTechnicalName' => 'bedrag',
				'getType' => 'number',
				'getSubtype' => 'progress',
				'getMandatory' => 1,
				'getNumberMin' => '0',
				'getNumberMax' => 100,
				'getNumberDecimals' => '2',
				'getSelectionOptions' => [
					['label' => 'Laag', 'value' => 'l'],
					['value' => 'midden'],
					['id' => 3],
					'Hoog',
					'',
					42,
				],
				'getRelationTableId' => '15',
			]
		);

		$descriptor = (new TablesEntityDescriptorsHost())->column($column);

		$this->assertSame(
			[
				'id' => 9,
				'title' => 'Bedrag',
				'technicalName' => 'bedrag',
				'type' => 'number',
				'subtype' => 'progress',
				'mandatory' => true,
				'numberMin' => 0.0,
				'numberMax' => 100.0,
				'numberDecimals' => 2,
				'selectionOptions' => ['Laag', 'midden', 'Hoog', '42'],
				'relationTargetTableId' => 15,
			],
			$descriptor
		);
	}//end testColumnDescriptorReadsEveryField()

	/**
	 * A column with no getters reads as an untitled, optional column without numbers or options.
	 *
	 * @return void
	 */
	public function testColumnDescriptorWithoutGettersReadsDefaults(): void {
		$descriptor = (new TablesEntityDescriptorsHost())->column(new TablesFakeEntity([]));

		$this->assertSame(
			[
				'id' => 0,
				'title' => '',
				'technicalName' => null,
				'type' => '',
				'subtype' => null,
				'mandatory' => false,
				'numberMin' => null,
				'numberMax' => null,
				'numberDecimals' => null,
				'selectionOptions' => [],
				'relationTargetTableId' => null,
			],
			$descriptor
		);
	}//end testColumnDescriptorWithoutGettersReadsDefaults()
}//end class
