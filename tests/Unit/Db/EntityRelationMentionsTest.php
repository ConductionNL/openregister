<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelationMentions;
use OCA\OpenRegister\Files\Db\EntityMention;
use PHPUnit\Framework\TestCase;

/**
 * The lookup of a relation row by file, entity, chunk and span.
 */
class EntityRelationMentionsTest extends TestCase {
	use RecordsQueries;

	/**
	 * Whether file 42 has a row for entity 7 in chunk 100 at 13..23.
	 *
	 * @return bool
	 */
	private function exists(): bool {
		return (new EntityRelationMentions(db: $this->recordingDb(), table: 'openregister_entity_relations'))
			->existsForFileAtPosition(fileId: 42, mention: new EntityMention(entityId: 7, chunkId: 100, positionStart: 13, positionEnd: 23));
	}//end exists()

	/**
	 * The query matches all five values and reads at most one row; a row found means it exists.
	 *
	 * @return void
	 */
	public function testARowWithAllFiveValuesExists(): void {
		$this->results = [[['id' => 5]]];

		$this->assertTrue(condition: $this->exists());
		$this->assertStringContainsString(needle: 'select(id) from(openregister_entity_relations) where(andX(eq(file_id, :p0), eq(entity_id, :p1), eq(chunk_id, :p2), eq(position_start, :p3), eq(position_end, :p4))) setMaxResults(1)', haystack: $this->sql());
		$this->assertSame(expected: [42, 7, 100, 13, 23], actual: [$this->bound(placeholder: ':p0'), $this->bound(placeholder: ':p1'), $this->bound(placeholder: ':p2'), $this->bound(placeholder: ':p3'), $this->bound(placeholder: ':p4')]);
	}//end testARowWithAllFiveValuesExists()

	/**
	 * No row found means it does not exist.
	 *
	 * @return void
	 */
	public function testNoRowMeansItDoesNotExist(): void {
		$this->results = [[]];

		$this->assertFalse(condition: $this->exists());
	}//end testNoRowMeansItDoesNotExist()
}//end class
