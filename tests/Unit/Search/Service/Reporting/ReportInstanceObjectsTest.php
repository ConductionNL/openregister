<?php

/**
 * Unit tests for an instance-wide report section: the same count on every register and
 * schema the reader may read, added up.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Kernel\Contracts\Core\AdhocAggregationInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\InstancePairAnswer;
use OCA\OpenRegister\Search\Service\Reporting\ReportInstanceObjects;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\InstancePairAnswer::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportInstanceObjects::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupRanking::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupShares::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportInstanceRoute::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SchemaNotInRegisterException::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportInstanceObjectsTest extends TestCase {

	/**
	 * The queries the runner received, as `[register, schema, query]`.
	 *
	 * @var list<array{0: string, 1: string, 2: AggregationQuery}>
	 */
	private array $sent = [];

	/**
	 * Two registers and three schemas holding objects: register 1 with schemas 10 and 11, register 2 with 12.
	 * The reader may not read schema 11; any other pair answers what `$answers` holds for it.
	 *
	 * @param array<string, array<string, mixed>> $answers Envelope per `register/schema`.
	 *
	 * @return ReportInstanceObjects The instance-wide runner.
	 */
	private function instance(array $answers): ReportInstanceObjects {
		$this->sent = [];
		$registers = self::pairsOf([[1, 10], [1, 11], [2, 12]]);

		$runner = $this->createMock(AdhocAggregationInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(
			function (string $registerRef, string $schemaRef, AggregationQuery $query) use ($answers): array {
				$this->sent[] = [$registerRef, $schemaRef, $query];
				if ($schemaRef === '11') {
					throw new NotAuthorizedException('You do not have permission to aggregate schema "secret".');
				}

				return ($answers[$registerRef.'/'.$schemaRef] ?? []);
			}
		);

		return new ReportInstanceObjects($registers, new InstancePairAnswer($runner, $this->createMock(LoggerInterface::class)));
	}//end instance()

	/**
	 * A pair lister answering the given `[registerId, schemaId]` pairs.
	 *
	 * @param list<array{0: int, 1: int}> $pairs The pairs.
	 *
	 * @return RegisterSchemaPairsInterface The lister.
	 */
	private static function pairsOf(array $pairs): RegisterSchemaPairsInterface {
		return new class ($pairs) implements RegisterSchemaPairsInterface {
			/**
			 * @param list<array{0: int, 1: int}> $pairs The pairs.
			 */
			public function __construct(private readonly array $pairs) {
			}

			/**
			 * @return array<array{registerId: int, schemaId: int}>
			 */
			public function getAllRegisterSchemaPairs(): array {
				return array_map(static fn (array $pair): array => ['registerId' => $pair[0], 'schemaId' => $pair[1]], $this->pairs);
			}
		};
	}//end pairsOf()

	private function services(bool $throwingLookup=false): AggregationControllerServices {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		if ($throwingLookup === true) {
			$runner->method('findSchema')->willThrowException(new RuntimeException('findSchema must not run before the refusal'));
		}

		return new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class));
	}//end services()

	private function sectionQuery(ReportInstanceObjects $instance, bool $throwingLookup=false): ReportSectionQuery {
		$services = $this->services(throwingLookup: $throwingLookup);

		return new ReportSectionQuery($services, null, new ReportSectionReaders(instance: $instance));
	}//end sectionQuery()

	private static function instanceSource(array $section = []): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['scope' => 'instance'], 'dateField' => '_created'], $section);
	}//end instanceSource()

	private static function period(): ReportPeriod {
		return new ReportPeriod('2026-01-01', '2026-03-31');
	}//end period()

	public function testAnInstanceWideTotalCountsEveryObjectTheReaderMayRead(): void {
		$instance = $this->instance(['1/10' => ['count' => 4], '2/12' => ['value' => 3], '1/11' => ['count' => 100]]);
		$data = $this->sectionQuery($instance)->data(self::instanceSource(), ['type' => 'total', 'title' => 'Objects'], self::period());

		$this->assertSame(['groups' => [['key' => 'Objects', 'value' => 7]]], $data, 'schema 11 is not readable, so its 100 objects are not counted');
		$this->assertSame([['1', '10'], ['1', '11'], ['2', '12']], array_map(static fn (array $sent): array => [$sent[0], $sent[1]], $this->sent));
	}//end testAnInstanceWideTotalCountsEveryObjectTheReaderMayRead()

	public function testFiltersAndThePeriodReachEveryPairAsOnAScopedSection(): void {
		$filters = ['@self.owner' => ['empty' => true], '@self.deleted' => ['empty' => false]];
		$instance = $this->instance(['1/10' => ['count' => 2], '2/12' => ['count' => 1]]);
		$this->sectionQuery($instance)->data(self::instanceSource(['filters' => $filters]), ['type' => 'total'], self::period());

		$scopedRunner = $this->createMock(AggregationRunnerInterface::class);
		$scopedSent = [];
		$scopedRunner->method('runAdhocByRef')->willReturnCallback(
			function (string $registerRef, string $schemaRef, AggregationQuery $query) use (&$scopedSent): array {
				$scopedSent[] = $query;
				return ['count' => 0];
			}
		);
		$scoped = new ReportSectionQuery(new AggregationControllerServices($scopedRunner, $this->createMock(TimeseriesRequestValidator::class)));
		$scopedSource = new ReportSectionSource(
			['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => '_created'],
			['filters' => $filters]
		);
		$scoped->data($scopedSource, ['type' => 'total'], self::period());

		$expected = array_merge($filters, ['_created' => ['gte' => '2026-01-01', 'lt' => '2026-04-01']]);
		$this->assertCount(3, $this->sent);
		foreach ($this->sent as [, , $query]) {
			$this->assertEquals($expected, $query->filter);
			$this->assertSame($scopedSent[0]->filter, $query->filter, 'the instance-wide filter is the scoped one');
		}
	}//end testFiltersAndThePeriodReachEveryPairAsOnAScopedSection()

	public function testAGroupedSectionAddsUpEachKeyAcrossThePairs(): void {
		$instance = $this->instance([
			'1/10' => ['groups' => [['key' => 'open', 'value' => 2], ['key' => 'closed', 'value' => 1]]],
			'2/12' => ['groups' => [['key' => 'open', 'value' => 5], ['key' => null, 'count' => 3]]],
		]);
		$data = $this->sectionQuery($instance)->data(self::instanceSource(), ['groupBy' => '@self.organisation'], self::period());

		$this->assertSame(['open', 'closed', null], array_column($data['groups'], 'key'));
		$this->assertSame([7, 1, 3], array_column($data['groups'], 'value'));
		$this->assertSame(['field' => '@self.organisation'], $this->sent[0][2]->groupBy);
	}//end testAGroupedSectionAddsUpEachKeyAcrossThePairs()

	public function testASchemaThatNoLongerResolvesAddsNothing(): void {
		$registers = self::pairsOf([[1, 10], [1, 99]]);
		$runner = $this->createMock(AdhocAggregationInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(
			static function (string $registerRef, string $schemaRef): array {
				if ($schemaRef === '99') {
					throw new RuntimeException('Schema 99 not found');
				}

				return ['count' => 6];
			}
		);

		$instance = new ReportInstanceObjects($registers, new InstancePairAnswer($runner, $this->createMock(LoggerInterface::class)));
		$result = $instance->run(AggregationQuery::grouped(metric: 'count', field: null, filter: [], groupBy: null));

		$this->assertSame(['count' => 6], $result);
	}//end testASchemaThatNoLongerResolvesAddsNothing()

	public function testAFailureOtherThanNotFoundIsLoggedAndRethrownNotCountedAsZero(): void {
		$registers = self::pairsOf([[1, 10], [2, 12]]);
		$runner = $this->createMock(AdhocAggregationInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(
			static function (string $registerRef, string $schemaRef): array {
				if ($schemaRef === '12') {
					throw new RuntimeException('SQLSTATE[HY000]: connection lost');
				}

				return ['count' => 6];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['register'] === '2' && $context['schema'] === '12')
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('connection lost');

		(new ReportInstanceObjects($registers, new InstancePairAnswer($runner, $logger)))->run(
			AggregationQuery::grouped(metric: 'count', field: null, filter: [], groupBy: null)
		);
	}//end testAFailureOtherThanNotFoundIsLoggedAndRethrownNotCountedAsZero()

	public function testASchemaNotFoundThroughTheResolverAddsNothingAndLogsNothing(): void {
		$registers = self::pairsOf([[1, 10], [1, 99]]);
		$runner = $this->createMock(AdhocAggregationInterface::class);
		$runner->method('runAdhocByRef')->willReturnCallback(
			static function (string $registerRef, string $schemaRef): array {
				if ($schemaRef === '99') {
					throw new RuntimeException('Register 1 holds no such schema', 0, new SchemaNotInRegisterException(schemaSlug: '99', registerId: 1));
				}

				return ['count' => 4];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$instance = new ReportInstanceObjects($registers, new InstancePairAnswer($runner, $logger));
		$result = $instance->run(AggregationQuery::grouped(metric: 'count', field: null, filter: [], groupBy: null));

		$this->assertSame(['count' => 4], $result);
	}//end testASchemaNotFoundThroughTheResolverAddsNothingAndLogsNothing()

	public function testOnlyACountAddsUp(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('can only count');
		$this->sectionQuery($this->instance([]))->data(self::instanceSource(), ['type' => 'total', 'metric' => 'sum', 'field' => 'amount'], self::period());
	}//end testOnlyACountAddsUp()

	public function testASeriesIsRefusedOnTheInstance(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`scope: instance` can only count');
		$this->sectionQuery($this->instance([]))->data(self::instanceSource(), ['type' => 'series'], self::period());
	}//end testASeriesIsRefusedOnTheInstance()

	public function testAPerObjectMetricIsRefusedOnTheInstance(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->sectionQuery($this->instance([]))->data(
			self::instanceSource(),
			['type' => 'metric', 'expression' => 'DATEDIFF(start, end)'],
			self::period()
		);
	}//end testAPerObjectMetricIsRefusedOnTheInstance()

	public function testAHistogramIsRefusedOnTheInstanceBeforeAnySchemaLookup(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`scope: instance` can only count');
		$this->sectionQuery($this->instance([]), throwingLookup: true)->data(
			self::instanceSource(),
			['type' => 'histogram', 'field' => 'amount', 'buckets' => [10, 20]],
			self::period()
		);
	}//end testAHistogramIsRefusedOnTheInstanceBeforeAnySchemaLookup()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function percentileSections(): array {
		return [
			'metric' => [['type' => 'metric', 'metric' => 'percentile', 'field' => 'amount']],
			'median expression' => [['type' => 'metric', 'expression' => 'MEDIAN(amount)']],
			'percentile expression' => [['type' => 'metric', 'expression' => 'p90(amount)']],
		];
	}//end percentileSections()

	#[DataProvider('percentileSections')]
	public function testAPercentileIsRefusedOnTheInstanceBeforeAnySchemaLookup(array $section): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`scope: instance` can only count');
		$this->sectionQuery($this->instance([]), throwingLookup: true)->data(self::instanceSource(), $section, self::period());
	}//end testAPercentileIsRefusedOnTheInstanceBeforeAnySchemaLookup()

	/**
	 * A field on a non-count section reaches no schema lookup with empty references: the refusal comes first.
	 *
	 * @return void
	 */
	public function testAFieldedNonCountSectionIsRefusedBeforeFindSchemaRuns(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('can only count');
		$this->sectionQuery($this->instance([]), throwingLookup: true)->data(
			self::instanceSource(),
			['type' => 'total', 'metric' => 'sum', 'field' => 'amount'],
			self::period()
		);
	}//end testAFieldedNonCountSectionIsRefusedBeforeFindSchemaRuns()

	public function testWithoutTheInstanceRunnerTheSectionIsRefused(): void {
		$query = new ReportSectionQuery($this->services());

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('not available here');
		$query->data(self::instanceSource(), ['type' => 'total'], self::period());
	}//end testWithoutTheInstanceRunnerTheSectionIsRefused()
}//end class
