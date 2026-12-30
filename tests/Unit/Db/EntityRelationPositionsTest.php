<?php

/**
 * The position reads of the entity-relation table.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelationPositions;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for EntityRelationPositions.
 */
#[CoversClass(EntityRelationPositions::class)]
class EntityRelationPositionsTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * The reads under test, on a recording connection.
	 *
	 * @return EntityRelationPositions
	 */
	private function positions(): EntityRelationPositions {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new EntityRelationPositions(db: $db, tableName: 'openregister_entity_relations');
	}//end positions()

	/**
	 * More than one IN() list of distinct files is read in chunks of at most 1000, and the rows are joined in order.
	 *
	 * @return void
	 */
	public function testFilesAreReadInChunksOfAtMostOneThousandDistinctIds(): void {
		$fileIds          = array_merge(range(1, 2001), range(1, 500));
		$this->queuedRows = [
			[['entity_id' => 1, 'file_id' => 1, 'position_start' => 0]],
			[['entity_id' => 2, 'file_id' => 1500, 'position_start' => 4]],
			[['entity_id' => 3, 'file_id' => 2001, 'position_start' => 9]],
		];

		$rows = $this->positions()->rowsOnFiles(fileIds: $fileIds);

		$this->assertSame(expected: [1, 2, 3], actual: array_column($rows, 'entity_id'));
		$log = implode("\n", $this->queryLog);
		$this->assertSame(expected: 3, actual: substr_count($log, 'executeQuery()'), message: 'three chunks: 1000, 1000 and 1');
		$this->assertStringContainsString(needle: 'from(openregister_entity_relations, NULL)', haystack: $log);
		$this->assertMatchesRegularExpression(pattern: '/^#1 param :p\d+ = \[1,2,.*,999,1000\],/m', string: $log, message: 'the first chunk is ids 1 to 1000');
		$this->assertMatchesRegularExpression(pattern: '/^#3 param :p\d+ = \[2001\],/m', string: $log, message: 'the repeated ids are read once');
		$this->assertStringContainsString(needle: 'expr.in(file_id,', haystack: $log);
	}//end testFilesAreReadInChunksOfAtMostOneThousandDistinctIds()

	/**
	 * No files means no query and no rows.
	 *
	 * @return void
	 */
	public function testNoFilesReadNothing(): void {
		$this->assertSame(expected: [], actual: $this->positions()->rowsOnFiles(fileIds: []));
		$this->assertSame(expected: [], actual: $this->queryLog);
	}//end testNoFilesReadNothing()
}//end class
