<?php

/**
 * AvgRetentionService clock-disagreement scenario test (avg-verwerkingsregister).
 *
 * When the AVG retention has expired but the archival clock still runs, the
 * pass must not delete the object and must report the disagreement.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionClockRefusalInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapper;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\Archival\ArchivalSchemaLookup;
use OCA\OpenRegister\Service\AvgRetentionObjects;
use OCA\OpenRegister\Service\AvgRetentionService;
use OCA\OpenRegister\Service\AvgRetentionSources;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An expired AVG retention that the archival clock overrules keeps the object.
 */
class AvgRetentionClockDisagreementScenarioTest extends TestCase {

	/**
	 * Object reader the pass reads candidates through.
	 *
	 * @var ObjectReaderInterface&MockObject
	 */
	private ObjectReaderInterface&MockObject $objects;

	/**
	 * Object writer the pass erases through.
	 *
	 * @var ObjectWriterInterface&MockObject
	 */
	private ObjectWriterInterface&MockObject $writer;

	/**
	 * Build a service whose audit-trail query answers with one overdue row.
	 *
	 * @param array<string, mixed>                $retention Retention block carried by the candidate.
	 * @param RetentionClockRefusalInterface|null $clocks    Reports whether the AVG and archival clocks disagree.
	 *
	 * @return AvgRetentionService
	 */
	private function service(array $retention, ?RetentionClockRefusalInterface $clocks): AvgRetentionService {
		$db = $this->createMock(IDBConnection::class);
		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$functionBuilder = $this->createMock(IFunctionBuilder::class);
		$result = $this->createMock(IResult::class);

		$expressionBuilder = $this->createMock(IExpressionBuilder::class);
		$expressionBuilder->method('eq')->willReturn('object = :p');

		$functionBuilder->method('max')->willReturn($this->createMock(IQueryFunction::class));
		$queryBuilder->method('func')->willReturn($functionBuilder);
		$queryBuilder->method('expr')->willReturn($expressionBuilder);
		$queryBuilder->method('select')->willReturnSelf();
		$queryBuilder->method('selectAlias')->willReturnSelf();
		$queryBuilder->method('from')->willReturnSelf();
		$queryBuilder->method('where')->willReturnSelf();
		$queryBuilder->method('groupBy')->willReturnSelf();
		$queryBuilder->method('having')->willReturnSelf();
		$queryBuilder->method('createNamedParameter')->willReturn(':p');
		$queryBuilder->method('executeQuery')->willReturn($result);
		$result->method('fetchAll')->willReturn(
			[
				[
					'object' => 7,
					'object_uuid' => 'candidate-1',
					'register' => 1,
					'schema' => 42,
				],
			]
		);
		$db->method('getQueryBuilder')->willReturn($queryBuilder);

		$activity = new Verwerkingsactiviteit();
		$activity->setUuid('activity-1');
		$activity->setName('Klachtafhandeling');
		$activity->setRetentionPeriod('P1Y');

		$activityMapper = $this->createMock(VerwerkingsactiviteitMapper::class);
		$activityMapper->method('findAll')->willReturn([$activity]);

		$candidate = new ObjectEntity();
		$candidate->setUuid('candidate-1');
		$candidate->setRegister('1');
		$candidate->setSchema('klacht');
		$candidate->setRetention($retention);

		$this->objects = $this->createMock(ObjectReaderInterface::class);
		$this->writer  = $this->createMock(ObjectWriterInterface::class);
		$this->objects->method('findUnscoped')->willReturn($candidate);

		// A REAL guard over a schema that declares no archival annotation: the
		// only thing that can refuse this candidate is the legal hold.
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturnCallback(
			static function (): Schema {
				$schema = new Schema();
				$schema->setSlug('klacht');
				$schema->setConfiguration([]);

				return $schema;
			}
		);
		$guard = new ArchivalRetentionGuard(new ArchivalSchemaLookup($schemaMapper, $this->createMock(LoggerInterface::class)));

		return new AvgRetentionService(
			new AvgRetentionSources($db, $activityMapper),
			new AvgRetentionObjects($this->objects, $guard, $this->writer),
			$this->createMock(LoggerInterface::class),
			$clocks
		);
	}//end service()

	/**
	 * Clocks that disagree: the object is not erased and the pass names the conflict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-retention-enforcement-must-automatically-trigger-deletion-or-anonymization
	 */
	public function testAnObjectWhoseArchivalClockStillRunsIsKeptAndTheConflictReported(): void {
		$clocks = $this->createMock(RetentionClockRefusalInterface::class);
		$clocks->method('refusalBodyFor')->willReturn(['reason' => 'avg P2Y expired, archival P10Y active']);
		$service = $this->service([], $clocks);

		$this->writer->expects($this->never())->method('update');

		$summary = $service->runRetentionPass();

		$this->assertSame(0, $summary['objectsErased']);
		$this->assertSame(1, $summary['objectsWithheld']);
		$this->assertSame('candidate-1', $summary['withheld'][0]['uuid']);
		$this->assertSame('RETENTION_CLOCKS_DISAGREE', $summary['withheld'][0]['ground']);
		$this->assertSame('avg P2Y expired, archival P10Y active', $summary['withheld'][0]['reason']);
	}//end testAnObjectWhoseArchivalClockStillRunsIsKeptAndTheConflictReported()

	/**
	 * Clocks that agree: the same overdue object is erased, so the refusal above is the clocks' doing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-retention-enforcement-must-automatically-trigger-deletion-or-anonymization
	 */
	public function testAnOverdueObjectWhoseClocksAgreeIsStillErased(): void {
		$clocks = $this->createMock(RetentionClockRefusalInterface::class);
		$clocks->method('refusalBodyFor')->willReturn(null);
		$service = $this->service([], $clocks);

		$this->writer->expects($this->once())->method('update');

		$summary = $service->runRetentionPass();

		$this->assertSame(1, $summary['objectsErased']);
		$this->assertSame(0, $summary['objectsWithheld']);
	}//end testAnOverdueObjectWhoseClocksAgreeIsStillErased()
}//end class
