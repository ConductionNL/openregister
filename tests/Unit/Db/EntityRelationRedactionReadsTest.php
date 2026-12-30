<?php

/**
 * Unit tests for EntityRelationRedactionReads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelationRedactionReads;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The redaction reads build the queries the mapper used to build, on the entity relation table.
 */
#[CoversClass(EntityRelationRedactionReads::class)]
final class EntityRelationRedactionReadsTest extends TestCase {
	use RecordsQueries;

	/**
	 * A file's entities are keyed by value, the first one wins and blank values are dropped.
	 *
	 * @return void
	 */
	public function testAFilesEntitiesAreKeyedByValue(): void {
		$this->results[] = [
			['id' => '7', 'type' => 'person', 'value' => 'Sanne de Vries'],
			['id' => '9', 'type' => 'organisation', 'value' => 'Sanne de Vries'],
			['id' => '10', 'type' => 'person', 'value' => ''],
		];

		$map = (new EntityRelationRedactionReads($this->recordingDb()))->findEntityIdsByValueForFile(301);

		$this->assertSame(['Sanne de Vries' => ['id' => 7, 'type' => 'person']], $map);
		$this->assertStringContainsString('from(openregister_entity_relations, r)', $this->sql());
	}//end testAFilesEntitiesAreKeyedByValue()

	/**
	 * Only the non-empty values marked to skip anonymisation come back.
	 *
	 * @return void
	 */
	public function testTheSkippedValuesOfAFile(): void {
		$this->results[] = [['value' => 'Gemeente Zuiddrecht'], ['value' => '']];

		$reads = new EntityRelationRedactionReads($this->recordingDb());

		$this->assertSame(['Gemeente Zuiddrecht'], $reads->findSkippedEntityValuesForFile(301));
		$this->assertSame([true, IQueryBuilder::PARAM_BOOL], $this->params[':p1']);
	}//end testTheSkippedValuesOfAFile()

	/**
	 * No files means no query at all.
	 *
	 * @return void
	 */
	public function testNoFilesReadsNothing(): void {
		$this->assertSame([], (new EntityRelationRedactionReads($this->recordingDb()))->findEntityIdsByValueForFiles([]));
		$this->assertSame([], $this->results);
	}//end testNoFilesReadsNothing()

	/**
	 * The file entities query joins the entity table and filters on the file.
	 *
	 * @return void
	 */
	public function testTheFileEntitiesQueryJoinsTheEntitiesOfOneFile(): void {
		$this->results[] = [['relation_id' => 1]];

		$rows = (new EntityRelationRedactionReads($this->recordingDb()))->findDetectionsForReview(301);

		$this->assertSame([['relation_id' => 1]], $rows);
		$this->assertStringContainsString('innerJoin(r, openregister_entities, e, eq(r.entity_id, e.id)) where(eq(r.file_id, :p0))', $this->sql());
		$this->assertStringContainsString('orderBy(r.position_start, ASC)', $this->sql());
	}//end testTheFileEntitiesQueryJoinsTheEntitiesOfOneFile()
}//end class
