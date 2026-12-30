<?php

/**
 * FallbackRowValues: the PHP path's row carries the metadata its filter names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Aggregation\FallbackRowValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Aggregation\FallbackRowValues::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class FallbackRowValuesTest extends TestCase {

	/**
	 * A stored object with data, an owner and a creation moment.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($data);
		$entity->setOwner('anna');
		$entity->setSchemaVersion('1.2.0');
		$entity->setCreated(new DateTime('2026-03-01T10:00:00+00:00'));
		return $entity;
	}//end entity()

	/**
	 * A filter on `_created` gets the object's creation moment; the data stays as it was.
	 *
	 * @return void
	 */
	public function testAddsTheMetadataColumnsTheFilterNames(): void {
		$row = (new FallbackRowValues())->row(
			entity: $this->entity(data: ['status' => 'open']),
			filter: ['_created' => ['gte' => '2026-01-01'], '_owner' => 'anna', '_schema_version' => '1.2.0', 'status' => 'open']
		);

		$this->assertSame('open', $row['status']);
		$this->assertSame('2026-03-01T10:00:00+00:00', $row['_created']);
		$this->assertSame('anna', $row['_owner']);
		$this->assertSame('1.2.0', $row['_schema_version']);
	}//end testAddsTheMetadataColumnsTheFilterNames()

	/**
	 * The object's own property wins over metadata of the same name.
	 *
	 * @return void
	 */
	public function testTheObjectsOwnUnderscorePropertyKeepsPrecedence(): void {
		$row = (new FallbackRowValues())->row(
			entity: $this->entity(data: ['_owner' => 'from-data']),
			filter: ['_owner' => 'from-data']
		);

		$this->assertSame('from-data', $row['_owner']);
	}//end testTheObjectsOwnUnderscorePropertyKeepsPrecedence()

	/**
	 * Without a metadata filter the row is exactly the object's data, and an unknown column adds nothing.
	 *
	 * @return void
	 */
	public function testLeavesTheRowAloneForOtherFilters(): void {
		$values = new FallbackRowValues();
		$entity = $this->entity(data: ['status' => 'open']);

		$this->assertSame($entity->getObject(), $values->row(entity: $entity, filter: ['status' => 'open']));
		$this->assertSame($entity->getObject(), $values->row(entity: $entity, filter: ['_no_such_column' => 'x']));
	}//end testLeavesTheRowAloneForOtherFilters()
}//end class
