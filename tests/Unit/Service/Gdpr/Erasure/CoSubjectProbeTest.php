<?php

/**
 * Which other data subjects a record also names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\Erasure\CoSubjectProbe;
use OCA\OpenRegister\Service\Gdpr\Erasure\SubjectPartyCounter;
use OCA\OpenRegister\Service\Gdpr\SubjectMatch;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Index values that are not the subject's own name another subject; an unreadable index counts as shared.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\CoSubjectProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\Erasure\SubjectPartyCounter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\SubjectMatch::class)]
final class CoSubjectProbeTest extends TestCase {

	/**
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The probe under test.
	 *
	 * @var CoSubjectProbe
	 */
	private CoSubjectProbe $probe;

	/**
	 * Build the probe over a mocked database and the real party counter.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db     = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->probe  = new CoSubjectProbe(db: $this->db, parties: new SubjectPartyCounter(), logger: $this->logger);
	}//end setUp()

	/**
	 * A match without types asks nothing of the database.
	 *
	 * @return void
	 */
	public function testNoTypesMeansNoOthers(): void {
		$this->db->expects($this->never())->method('getQueryBuilder');

		$match = new SubjectMatch(object: $this->object(uuid: 'obj-1'), matched: [['value' => 'x']]);

		$this->assertSame([], $this->probe->otherSubjectsOn(match: $match, subjectId: 'x'));
	}//end testNoTypesMeansNoOthers()

	/**
	 * An object without a uuid asks nothing of the database.
	 *
	 * @return void
	 */
	public function testNoUuidMeansNoOthers(): void {
		$this->db->expects($this->never())->method('getQueryBuilder');

		$match = new SubjectMatch(object: new ObjectEntity(), matched: [['type' => 'bsn', 'value' => 'x']]);

		$this->assertSame([], $this->probe->otherSubjectsOn(match: $match, subjectId: 'x'));
	}//end testNoUuidMeansNoOthers()

	/**
	 * Index values that are the subject's own are skipped; the types of the rest come back once each.
	 *
	 * @return void
	 */
	public function testTheTypesOfOtherValuesComeBack(): void {
		$this->queryReturns(
			rows: [
				['type' => 'bsn', 'value' => ' BSN-1 '],
				['type' => 'email', 'value' => 'jan@example.nl'],
				['type' => 'bsn', 'value' => 'bsn-2'],
				['type' => 'bsn', 'value' => 'bsn-3'],
				['type' => 'email', 'value' => ''],
				['type' => '', 'value' => 'someone'],
			],
			types: ['bsn', 'email']
		);

		$match = new SubjectMatch(
			object: $this->object(uuid: 'obj-1'),
			matched: [['type' => 'bsn', 'value' => 'bsn-1'], ['type' => 'email', 'value' => 'Jan@Example.nl'], ['type' => 'bsn', 'value' => 'bsn-1']]
		);

		$this->assertSame(['bsn'], $this->probe->otherSubjectsOn(match: $match, subjectId: 'bsn-1'));
	}//end testTheTypesOfOtherValuesComeBack()

	/**
	 * When the index holds only the subject's own values, nobody else is named.
	 *
	 * @return void
	 */
	public function testOnlyOwnValuesMeansNoOthers(): void {
		$this->queryReturns(rows: [['type' => 'bsn', 'value' => 'bsn-1']], types: ['bsn']);

		$match = new SubjectMatch(object: $this->object(uuid: 'obj-1'), matched: [['type' => 'bsn', 'value' => 'bsn-1']]);

		$this->assertSame([], $this->probe->otherSubjectsOn(match: $match, subjectId: 'bsn-1'));
	}//end testOnlyOwnValuesMeansNoOthers()

	/**
	 * An unreadable index returns every matched type, so the record is treated as shared, and logs why.
	 *
	 * @return void
	 */
	public function testAnUnreadableIndexAssumesShared(): void {
		$this->db->method('getQueryBuilder')->willThrowException(new RuntimeException('table missing'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			['uuid' => 'obj-1', 'error' => 'table missing']
		);

		$match = new SubjectMatch(
			object: $this->object(uuid: 'obj-1'),
			matched: [['type' => 'bsn', 'value' => 'a'], ['type' => 'email', 'value' => 'b'], ['type' => 'bsn', 'value' => 'c']]
		);

		$this->assertSame(['bsn', 'email'], $this->probe->otherSubjectsOn(match: $match, subjectId: 'a'));
	}//end testAnUnreadableIndexAssumesShared()

	/**
	 * Make the query builder return these rows, and check the object's uuid and the types are bound.
	 *
	 * @param array<int, array<string, string>> $rows  The index rows.
	 * @param array<int, string>                $types The types the query must ask for.
	 *
	 * @return void
	 */
	private function queryReturns(array $rows, array $types): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$result->expects($this->once())->method('closeCursor');

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['selectDistinct', 'from', 'innerJoin', 'where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->expects($this->exactly(2))->method('createNamedParameter')->willReturnCallback(
			function ($value, $type = null) use ($types) {
				if (is_array($value) === true) {
					$this->assertSame($types, $value);
					$this->assertSame(IQueryBuilder::PARAM_STR_ARRAY, $type);
					return ':types';
				}

				$this->assertSame('obj-1', $value);
				return ':uuid';
			}
		);
		$qb->method('executeQuery')->willReturn($result);

		$this->db->method('getQueryBuilder')->willReturn($qb);
	}//end queryReturns()

	/**
	 * An object with this uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()
}//end class
