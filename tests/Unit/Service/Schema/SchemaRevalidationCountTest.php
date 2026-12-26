<?php

/**
 * Unit tests for SchemaRevalidationCount: the invalid count of a schema's latest completed revalidation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntry;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationCount;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Which run is read, where its count comes from, and every failure that yields null.
 */
class SchemaRevalidationCountTest extends TestCase {

	/**
	 * The run mapper double.
	 *
	 * @var SchemaRunMapperInterface&MockObject
	 */
	private SchemaRunMapperInterface&MockObject $runMapper;

	/**
	 * The run entry mapper double.
	 *
	 * @var SchemaRunEntryMapperInterface&MockObject
	 */
	private SchemaRunEntryMapperInterface&MockObject $entryMapper;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->runMapper   = $this->createMock(originalClassName: SchemaRunMapperInterface::class);
		$this->entryMapper = $this->createMock(originalClassName: SchemaRunEntryMapperInterface::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return SchemaRevalidationCount The service.
	 */
	private function service(): SchemaRevalidationCount {
		$runs = new SchemaPopulationRuns(
			runMapper: $this->runMapper,
			runEntryMapper: $this->entryMapper,
			schemaMapper: $this->createMock(originalClassName: SchemaMapperInterface::class),
			objectSource: $this->createMock(originalClassName: ObjectOperationsInterface::class)
		);
		return new SchemaRevalidationCount(runs: $runs);
	}//end count()

	/**
	 * A run of a type and state, with an id and an optional report.
	 *
	 * @param int        $id     The run id.
	 * @param string     $type   The run type.
	 * @param string     $state  The run state.
	 * @param array|null $report The report.
	 *
	 * @return SchemaRun The run.
	 */
	private function schemaRun(int $id, string $type, string $state, ?array $report=null): SchemaRun {
		$run = new SchemaRun();
		$run->setId($id);
		$run->setType($type);
		$run->setState($state);
		$run->setReport($report);
		return $run;
	}//end run()

	/**
	 * The first completed revalidation wins, skipping other types and states, and its report's invalid count is used.
	 *
	 * @return void
	 */
	public function testReadsTheFirstCompletedRevalidationReport(): void {
		$this->runMapper->method('findBySchema')->with(5)->willReturn(
			[
				$this->schemaRun(id: 1, type: SchemaRun::TYPE_REVALIDATION, state: 'running', report: ['invalid' => 99]),
				$this->schemaRun(id: 2, type: 'migration', state: SchemaRun::STATE_COMPLETED, report: ['invalid' => 98]),
				$this->schemaRun(id: 3, type: SchemaRun::TYPE_REVALIDATION, state: SchemaRun::STATE_COMPLETED, report: ['invalid' => '4']),
				$this->schemaRun(id: 4, type: SchemaRun::TYPE_REVALIDATION, state: SchemaRun::STATE_COMPLETED, report: ['invalid' => 1]),
			]
		);
		$this->entryMapper->expects($this->never())->method('findByRun');

		$this->assertSame(expected: 4, actual: $this->service()->latestInvalidCount(schemaId: 5));
	}//end testReadsTheFirstCompletedRevalidationReport()

	/**
	 * Without an invalid count in the report, the run's invalid entries are counted.
	 *
	 * @return void
	 */
	public function testCountsInvalidEntriesWhenTheReportHasNone(): void {
		$completed = $this->schemaRun(id: 8, type: SchemaRun::TYPE_REVALIDATION, state: SchemaRun::STATE_COMPLETED);
		$this->runMapper->method('findBySchema')->willReturn([$completed]);
		$this->entryMapper->expects($this->once())->method('findByRun')
			->with(
				8,
				$this->callback(callback: static fn (OutcomeFilter $filter): bool => $filter == new OutcomeFilter(outcome: SchemaRunEntry::OUTCOME_INVALID))
			)
			->willReturn([new SchemaRunEntry(), new SchemaRunEntry()]);

		$this->assertSame(expected: 2, actual: $this->service()->latestInvalidCount(schemaId: 5));
	}//end testCountsInvalidEntriesWhenTheReportHasNone()

	/**
	 * No completed revalidation gives null.
	 *
	 * @return void
	 */
	public function testNoCompletedRevalidationGivesNull(): void {
		$this->runMapper->method('findBySchema')->willReturn([$this->schemaRun(id: 1, type: SchemaRun::TYPE_REVALIDATION, state: 'failed')]);

		$this->assertNull(actual: $this->service()->latestInvalidCount(schemaId: 5));
	}//end testNoCompletedRevalidationGivesNull()

	/**
	 * A failing run lookup gives null.
	 *
	 * @return void
	 */
	public function testRunLookupFailureGivesNull(): void {
		$this->runMapper->method('findBySchema')->willThrowException(new RuntimeException('database gone'));

		$this->assertNull(actual: $this->service()->latestInvalidCount(schemaId: 5));
	}//end testRunLookupFailureGivesNull()

	/**
	 * A failing entry lookup gives null.
	 *
	 * @return void
	 */
	public function testEntryLookupFailureGivesNull(): void {
		$completed = $this->schemaRun(id: 8, type: SchemaRun::TYPE_REVALIDATION, state: SchemaRun::STATE_COMPLETED, report: []);
		$this->runMapper->method('findBySchema')->willReturn([$completed]);
		$this->entryMapper->method('findByRun')->willThrowException(new RuntimeException('database gone'));

		$this->assertNull(actual: $this->service()->latestInvalidCount(schemaId: 5));
	}//end testEntryLookupFailureGivesNull()

}//end class
