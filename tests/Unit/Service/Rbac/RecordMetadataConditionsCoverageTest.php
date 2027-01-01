<?php

/**
 * RecordMetadataConditions: the field list built on first use, and the list-query column of a key.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\RecordMetadataConditions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class RecordMetadataConditionsCoverageTest extends TestCase {

	/**
	 * Clear the per-process field cache so fields() builds it again.
	 *
	 * @return void
	 */
	private function resetFieldCache(): void {
		$property = new \ReflectionProperty(RecordMetadataConditions::class, 'fields');
		$property->setValue(null, null);
	}//end resetFieldCache()

	/**
	 * On first use the field list is the envelope plus the uuid alias, then it is cached.
	 *
	 * @return void
	 */
	public function testFieldsAreBuiltFromTheEnvelopeAndCached(): void {
		$this->resetFieldCache();
		$conditions = new RecordMetadataConditions();

		$expected = array_merge(
			array_map('strval', array_keys((new ObjectEntity())->getMatchEnvelope()['@self'])),
			['uuid']
		);
		$this->assertSame($expected, $conditions->fields());

		$cached = (new \ReflectionProperty(RecordMetadataConditions::class, 'fields'))->getValue();
		$this->assertSame($expected, $cached);
		$this->assertSame($expected, (new RecordMetadataConditions())->fields());
	}//end testFieldsAreBuiltFromTheEnvelopeAndCached()

	/**
	 * A freshly built field list is what unknownKeys() checks against.
	 *
	 * @return void
	 */
	public function testUnknownKeysUsesTheFreshFieldList(): void {
		$this->resetFieldCache();
		$conditions = new RecordMetadataConditions();

		$this->assertSame(
			['_published', '@self.nope'],
			$conditions->unknownKeys(['_published' => 1, '_uuid' => 'x', '@self.nope' => 2, 'title' => 'a'])
		);
	}//end testUnknownKeysUsesTheFreshFieldList()

	/**
	 * `_id` and `@self.id` read the uuid column, `@self.x` reads `_x`, any other key is as given.
	 *
	 * @return void
	 */
	public function testColumnKeyMapsKeysToListQueryColumns(): void {
		$conditions = new RecordMetadataConditions();

		$this->assertSame('_uuid', $conditions->columnKey('_id'));
		$this->assertSame('_uuid', $conditions->columnKey('@self.id'));
		$this->assertSame('_owner', $conditions->columnKey('@self.owner'));
		$this->assertSame('_owner', $conditions->columnKey('_owner'));
		$this->assertSame('title', $conditions->columnKey('title'));
	}//end testColumnKeyMapsKeysToListQueryColumns()
}//end class
