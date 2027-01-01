<?php

/**
 * Tests that a condition on SUM, AVG, MIN or MAX is refused before any object is read when its field is not on the schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-grouped-calculated-columns/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;

final class ReportConditionFieldsTest extends TestCase {

	/** @var int How many aggregation queries were sent. */
	private int $reads = 0;

	private function query(): ReportSectionQuery {
		$this->reads = 0;
		$schema = $this->createStub(Schema::class);
		$schema->method('getProperties')->willReturn(['total' => ['type' => 'number'], 'status' => ['type' => 'string'], 'staff' => ['type' => 'string']]);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn($schema);
		$runner->method('runAdhocByRef')->willReturnCallback(function (string $registerRef, string $schemaRef, AggregationQuery $query): array {
			$this->reads++;
			return ['groups' => [['key' => 'ann', 'value' => 10]]];
		});

		return new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)));
	}

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'shop', 'schema' => 'posTransaction']], []);
	}

	public function testTheExpressionNamesTheFieldsOfItsConditions(): void {
		$text       = "SUM(total, status!='refunded') - AVG(total, staff='x') + COUNT(kind='y')";
		$expression = new ReportMetricExpression($text);

		$this->assertSame(['status', 'staff'], $expression->conditionFields());
		$this->assertSame([], (new ReportMetricExpression('SUM(total) / COUNT(*)'))->conditionFields());
	}

	public function testAnUnknownConditionFieldIsRefusedBeforeAnyObjectIsRead(): void {
		$query = $this->query();

		try {
			$section = ['type' => 'metric', 'expression' => "SUM(total, nothing='x')"];
			$query->data(self::source(), $section, new ReportPeriod(from: '2026-01-01', to: '2026-03-31'));
			$this->fail('The condition on a missing field was not refused.');
		} catch (InvalidArgumentException $refusal) {
			$this->assertStringContainsString('"nothing"', $refusal->getMessage());
		}

		$this->assertSame(0, $this->reads);
	}

	public function testAKnownConditionFieldRuns(): void {
		$query = $this->query();

		$net     = "SUM(total, status!='refunded') - SUM(total, status='refunded')";
		$section = ['type' => 'metric', 'groupBy' => 'staff', 'expression' => $net];
		$query->data(self::source(), $section, new ReportPeriod(from: '2026-01-01', to: '2026-03-31'));

		$this->assertGreaterThan(0, $this->reads);
	}

	/**
	 * A column expression names its own condition field.
	 *
	 * @return void
	 */
	public function testAColumnExpressionOfAGroupedSectionIsCheckedToo(): void {
		$query = $this->query();

		$this->expectException(exception: InvalidArgumentException::class);
		$metrics = [['metric' => 'count'], ['expression' => "SUM(total, nothing='x')", 'as' => 'net']];
		$query->data(self::source(), ['groupBy' => 'staff', 'metrics' => $metrics], new ReportPeriod(from: '2026-01-01', to: '2026-03-31'));
	}

	/**
	 * A metadata field of the object is not a schema property and is never refused.
	 *
	 * @return void
	 */
	public function testAMetadataConditionFieldIsNotRefused(): void {
		$query   = $this->query();
		$section = ['type' => 'metric', 'expression' => "SUM(total, @self.owner='x')"];

		$query->data(self::source(), $section, new ReportPeriod(from: '2026-01-01', to: '2026-03-31'));

		$this->assertGreaterThan(0, $this->reads);
	}

	/**
	 * A dotted condition field is checked on its first segment, as a path into a property.
	 *
	 * @return void
	 */
	public function testADottedConditionFieldIsCheckedOnItsFirstSegment(): void {
		$query   = $this->query();
		$section = ['type' => 'metric', 'expression' => "SUM(total, status.code='x')"];

		$query->data(self::source(), $section, new ReportPeriod(from: '2026-01-01', to: '2026-03-31'));

		$this->assertGreaterThan(0, $this->reads);
	}
}
