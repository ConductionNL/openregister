<?php

/**
 * EntityRelationMapper: the reads per file and per entity that anonymisation builds on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\EntityRelationRedactionReads;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * find(), findByFileId(), findByEntityId(), findEntityIdsByValueForFile() and findSkippedEntityValuesForFile().
 *
 * @covers \OCA\OpenRegister\Db\EntityRelationMapper
 * @uses   \OCA\OpenRegister\Db\EntityRelation
 */
final class EntityRelationMapperFileReadsTest extends TestCase {
	use RecordsQueries;

	/**
	 * The mapper over the recording connection.
	 *
	 * @return EntityRelationMapper
	 */
	private function mapper(): EntityRelationMapper {
		return new EntityRelationMapper(
			$this->recordingDb(),
			new EntityRelationDecisionNotices($this->createMock(AuditTrailMapperInterface::class), $this->createMock(EntityEventsInterface::class)),
			$this->createMock(IUserSession::class),
			new NullLogger()
		);
	}//end mapper()

	/**
	 * The per-file reads over the recording connection.
	 *
	 * @return EntityRelationRedactionReads
	 */
	private function reads(): EntityRelationRedactionReads {
		return new EntityRelationRedactionReads(db: $this->recordingDb());
	}//end reads()

	public function testARelationByIdOrMissing(): void {
		$this->results = [[['id' => 4]], []];
		$mapper = $this->mapper();

		$this->assertSame(4, $mapper->find(4)->getId());
		$this->assertSame('select(*) from(openregister_entity_relations) where(eq(id, :p0)) executeQuery()', $this->sql(0));

		$this->expectException(DoesNotExistException::class);
		$mapper->find(5);
	}//end testARelationByIdOrMissing()

	public function testRelationsOfAFileAndOfAnEntity(): void {
		$this->results = [[['id' => 1], ['id' => 2]], [['id' => 3]]];
		$mapper = $this->mapper();

		$this->assertCount(2, $mapper->findByFileId(301));
		$this->assertCount(1, $mapper->findByEntityId(9));
		$this->assertSame('select(*) from(openregister_entity_relations) where(eq(file_id, :p0)) executeQuery()', $this->sql(0));
		$this->assertSame('select(*) from(openregister_entity_relations) where(eq(entity_id, :p1)) executeQuery()', $this->sql(1));
		$this->assertSame([[301, IQueryBuilder::PARAM_INT], [9, IQueryBuilder::PARAM_INT]], array_values($this->params));
	}//end testRelationsOfAFileAndOfAnEntity()

	public function testAFilesEntitiesAreKeyedByValueFirstOneWinsAndBlanksAreDropped(): void {
		$this->results[] = [
			['id' => '7', 'type' => 'person', 'value' => 'Sanne de Vries'],
			['id' => '8', 'type' => 'email', 'value' => 'sanne@example.org'],
			['id' => '9', 'type' => 'organisation', 'value' => 'Sanne de Vries'],
			['id' => '10', 'type' => 'person', 'value' => ''],
		];

		$map = $this->reads()->findEntityIdsByValueForFile(301);

		$this->assertSame(
			['Sanne de Vries' => ['id' => 7, 'type' => 'person'], 'sanne@example.org' => ['id' => 8, 'type' => 'email']],
			$map
		);
		$this->assertSame(
			'selectDistinct([e.id, e.type, e.value]) from(openregister_entity_relations, r) innerJoin(r, openregister_entities, e, eq(r.entity_id, e.id)) where(eq(r.file_id, :p0)) executeQuery()',
			$this->sql()
		);
	}//end testAFilesEntitiesAreKeyedByValueFirstOneWinsAndBlanksAreDropped()

	public function testTheValuesMarkedToSkipAnonymisationOfAFile(): void {
		$this->results[] = [['value' => 'Gemeente Zuiddrecht'], ['value' => ''], ['value' => 'Raadhuisplein 1']];

		$this->assertSame(['Gemeente Zuiddrecht', 'Raadhuisplein 1'], $this->reads()->findSkippedEntityValuesForFile(301));
		$this->assertSame(
			'selectDistinct(e.value) from(openregister_entity_relations, r) innerJoin(r, openregister_entities, e, eq(r.entity_id, e.id)) where(eq(r.file_id, :p0)) andWhere(eq(r.skip_anonymization, :p1)) executeQuery()',
			$this->sql()
		);
		$this->assertSame([true, IQueryBuilder::PARAM_BOOL], $this->params[':p1']);
	}//end testTheValuesMarkedToSkipAnonymisationOfAFile()
}//end class
