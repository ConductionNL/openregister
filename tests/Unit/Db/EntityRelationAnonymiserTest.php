<?php

/**
 * The anonymisation queries of the entity-relation table.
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

use OCA\OpenRegister\Db\EntityRelationAnonymiser;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for EntityRelationAnonymiser.
 */
#[CoversClass(EntityRelationAnonymiser::class)]
class EntityRelationAnonymiserTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * The queries under test, on a recording connection.
	 *
	 * @return EntityRelationAnonymiser
	 */
	private function anonymiser(): EntityRelationAnonymiser {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new EntityRelationAnonymiser(db: $db, tableName: 'openregister_entity_relations');
	}//end anonymiser()

	/**
	 * One update per entity stores its own placeholder, and the affected rows are summed.
	 *
	 * @return void
	 */
	public function testEachEntityGetsItsOwnPlaceholderAndTheRowsAreSummed(): void {
		$this->affectedRows = 2;

		$total = $this->anonymiser()->markWithPlaceholders(fileId: 3, placeholders: [7 => '[PERSOON: 1]', 8 => '[PERSOON: 2]']);

		$this->assertSame(expected: 4, actual: $total);
		$log = implode("\n", $this->queryLog);
		$this->assertSame(expected: 2, actual: substr_count($log, 'executeStatement()'), message: 'one update per entity');
		$this->assertMatchesRegularExpression(pattern: '/^#1 param :p\d+ = \[PERSOON: 1\]/m', string: $log);
		$this->assertMatchesRegularExpression(pattern: '/^#2 param :p\d+ = \[PERSOON: 2\]/m', string: $log);
		foreach (['#1', '#2'] as $builder) {
			$found = preg_match('/^' . $builder . ' expr\.eq\(skip_anonymization, (:p\d+)/m', $log, $match);
			$this->assertSame(expected: 1, actual: $found, message: 'the update of ' . $builder . ' excludes skipped rows');
			$this->assertMatchesRegularExpression(pattern: '/^' . $builder . ' param ' . $match[1] . ' = false\b/m', string: $log);
		}
	}//end testEachEntityGetsItsOwnPlaceholderAndTheRowsAreSummed()

	/**
	 * No placeholders means no update.
	 *
	 * @return void
	 */
	public function testNoPlaceholdersUpdateNothing(): void {
		$this->assertSame(expected: 0, actual: $this->anonymiser()->markWithPlaceholders(fileId: 3, placeholders: []));
		$this->assertSame(expected: [], actual: $this->queryLog);
	}//end testNoPlaceholdersUpdateNothing()

	/**
	 * The anonymised-rows select reads the given columns of a file's anonymized rows, in position order.
	 *
	 * @return void
	 */
	public function testTheAnonymisedRowsQuerySelectsAFilesAnonymizedRowsInOrder(): void {
		$this->anonymiser()->anonymisedRowsQuery(fileId: 3, columns: ['r.id', 'e.value']);

		$log = implode("\n", $this->queryLog);
		$this->assertStringContainsString(needle: 'select(r.id, e.value)', haystack: $log);
		$this->assertStringContainsString(needle: 'from(openregister_entity_relations, r)', haystack: $log);
		$this->assertStringContainsString(needle: 'expr.eq(r.anonymized,', haystack: $log);
		$this->assertStringContainsString(needle: 'orderBy(r.position_start, ASC)', haystack: $log);
		$this->assertStringNotContainsString(needle: 'executeQuery()', haystack: $log, message: 'the caller runs the query');
	}//end testTheAnonymisedRowsQuerySelectsAFilesAnonymizedRowsInOrder()
}//end class
