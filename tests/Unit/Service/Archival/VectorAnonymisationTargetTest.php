<?php

/**
 * Tests for the anonymisation target that deletes a record's semantic search vectors.
 *
 * Pins that preparing only counts the record's vectors, that applying deletes
 * them, that both are restricted to the `object` entity type and to the record's
 * uuid (plus its numeric id when one is known, as a string), and that an
 * unreachable database stops prepare before anything is deleted.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\AnonymisationPlan;
use OCA\OpenRegister\Service\Archival\AnonymisedPayload;
use OCA\OpenRegister\Service\Archival\VectorAnonymisationTarget;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for VectorAnonymisationTarget.
 */
class VectorAnonymisationTargetTest extends TestCase {

	private IDBConnection&MockObject $db;

	private IQueryBuilder&MockObject $qb;

	/**
	 * @var array<int, array{0: mixed, 1: int|null}> The named parameters created, in order.
	 */
	private array $parameters = [];

	private IQueryFunction&MockObject $countFunction;

	private AnonymisationPlan $plan;

	protected function setUp(): void {
		parent::setUp();
		$this->parameters = [];
		$expr             = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('eq-expression');
		$expr->method('in')->willReturn('in-expression');
		$this->countFunction = $this->createMock(IQueryFunction::class);
		$func                = $this->createMock(IFunctionBuilder::class);
		$func->method('count')->willReturn($this->countFunction);

		$this->qb = $this->createMock(IQueryBuilder::class);
		$this->qb->method('expr')->willReturn($expr);
		$this->qb->method('func')->willReturn($func);
		$this->qb->method('select')->willReturnSelf();
		$this->qb->method('delete')->willReturnSelf();
		$this->qb->method('from')->willReturnSelf();
		$this->qb->method('where')->willReturnSelf();
		$this->qb->method('andWhere')->willReturnSelf();
		$this->qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value, mixed $type = null): string {
				$this->parameters[] = [$value, $type];
				return ':param' . count($this->parameters);
			}
		);

		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getQueryBuilder')->willReturn($this->qb);
		$this->plan = new AnonymisationPlan(
			'uuid-5',
			'standard',
			new AnonymisedPayload(['name' => 'Alice'], ['name' => 'p'], ['name'], []),
			'salt'
		);
	}

	public function testItNamesItselfForTheRefusalAndTheReport(): void {
		$this->assertSame('the semantic search vectors', (new VectorAnonymisationTarget($this->db))->name());
	}

	public function testPrepareOnlyCountsTheRecordsVectorsByUuid(): void {
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->expects($this->once())->method('fetchOne');
		$result->expects($this->once())->method('closeCursor');
		$this->qb->expects($this->once())->method('select')->with($this->countFunction)->willReturnSelf();
		$this->qb->expects($this->once())->method('from')->with('openregister_vectors')->willReturnSelf();
		$this->qb->expects($this->once())->method('executeQuery')->willReturn($result);
		$this->qb->expects($this->never())->method('executeStatement');
		$this->qb->expects($this->never())->method('delete');

		(new VectorAnonymisationTarget($this->db))->prepare($this->plan);

		$this->assertSame('object', $this->parameters[0][0]);
		$this->assertSame(['uuid-5'], $this->parameters[1][0]);
		$this->assertSame(IQueryBuilder::PARAM_STR_ARRAY, $this->parameters[1][1]);
	}

	public function testApplyDeletesTheRecordsVectorsByUuidAndNumericId(): void {
		$this->qb->expects($this->once())->method('delete')->with('openregister_vectors')->willReturnSelf();
		$this->qb->expects($this->once())->method('executeStatement')->willReturn(2);
		$this->qb->expects($this->never())->method('executeQuery');

		(new VectorAnonymisationTarget($this->db, 42))->apply($this->plan);

		$this->assertSame('object', $this->parameters[0][0]);
		$this->assertSame(['uuid-5', '42'], $this->parameters[1][0]);
	}

	public function testAnUnreachableDatabaseStopsPrepareBeforeAnythingIsDeleted(): void {
		$this->qb->method('executeQuery')->willThrowException(new \RuntimeException('db down'));
		$this->qb->expects($this->never())->method('executeStatement');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('db down');

		(new VectorAnonymisationTarget($this->db))->prepare($this->plan);
	}
}
