<?php

/**
 * The column lists EntityRelationMapper reads from entity-relation-columns.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelationMapper;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins entity-relation-columns.json: the per-file entity columns, and the
 * anonymised read as those columns plus the bases and anonymisation flags.
 */
class EntityRelationColumnsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, list<string>>
	 */
	private function lists(): array {
		$file = dirname((new ReflectionClass(EntityRelationMapper::class))->getFileName()) . '/entity-relation-columns.json';

		return json_decode((string) file_get_contents($file), true, 3, JSON_THROW_ON_ERROR);
	}//end lists()

	/**
	 * The per-file entity read selects these eight expressions, in order.
	 *
	 * @return void
	 */
	public function testFileEntityColumns(): void {
		$this->assertSame(
			expected: [
				'r.id as relation_id', 'r.entity_id', 'r.position_start', 'r.position_end', 'r.confidence',
				'e.type as entity_type', 'e.value as entity_value', 'e.category',
			],
			actual: $this->lists()['fileEntity']
		);
	}//end testFileEntityColumns()

	/**
	 * The anonymised read is the file entity columns plus four relation columns.
	 *
	 * @return void
	 */
	public function testAnonymisedEntityColumnsExtendTheFileEntityColumns(): void {
		$lists = $this->lists();

		$this->assertSame(expected: [], actual: array_values(array_diff($lists['fileEntity'], $lists['anonymisedEntity'])));
		$this->assertSame(
			expected: ['r.bases', 'r.skip_anonymization', 'r.anonymized', 'r.anonymized_value'],
			actual: array_values(array_diff($lists['anonymisedEntity'], $lists['fileEntity']))
		);
	}//end testAnonymisedEntityColumnsExtendTheFileEntityColumns()
}//end class
