<?php

/**
 * Tests for the aggregation validators' value holders: GroupByMember, JoinClause,
 * AggregationSpecEntry, MetricsDeclaration and ValidatedTimeseriesRequest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationSpecEntry;
use OCA\OpenRegister\Search\Service\Aggregation\GroupByMember;
use OCA\OpenRegister\Search\Service\Aggregation\JoinClause;
use OCA\OpenRegister\Search\Service\Aggregation\MetricEntrySite;
use OCA\OpenRegister\Search\Service\Aggregation\MetricsDeclaration;
use OCA\OpenRegister\Search\Service\Aggregation\ValidatedTimeseriesRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GroupByMember::class)]
#[CoversClass(JoinClause::class)]
#[CoversClass(AggregationSpecEntry::class)]
#[CoversClass(MetricsDeclaration::class)]
#[CoversClass(ValidatedTimeseriesRequest::class)]
#[UsesClass(MetricEntrySite::class)]
class AggregationValueHoldersTest extends TestCase {

	public function testAGroupByMemberKeepsItsAggregationFieldAndContext(): void {
		$member = new GroupByMember('per-status', 'status', ['type'], ['status', 'type']);

		$this->assertSame('per-status', $member->name);
		$this->assertSame('status', $member->field);
		$this->assertSame(['type'], $member->earlier);
		$this->assertSame(['status', 'type'], $member->propKeys);
	}//end testAGroupByMemberKeepsItsAggregationFieldAndContext()

	public function testAJoinClauseKeepsTheJoinAndTheWholeSpec(): void {
		$join = ['schema' => 'party', 'on' => 'applicant'];
		$spec = ['metric' => 'count', 'join' => $join];
		$clause = new JoinClause('per-party', $join, $spec, ['applicant']);

		$this->assertSame('per-party', $clause->name);
		$this->assertSame($join, $clause->join);
		$this->assertSame($spec, $clause->spec);
		$this->assertSame(['applicant'], $clause->propKeys);
	}//end testAJoinClauseKeepsTheJoinAndTheWholeSpec()

	public function testASpecEntryKeepsItsNameAndSpec(): void {
		$entry = new AggregationSpecEntry('per-status', ['metric' => 'count']);

		$this->assertSame('per-status', $entry->name);
		$this->assertSame(['metric' => 'count'], $entry->spec);
	}//end testASpecEntryKeepsItsNameAndSpec()

	public function testAMetricsDeclarationPointsAtOneEntryAsASite(): void {
		$declaration = new MetricsDeclaration('totals', [['metric' => 'sum', 'field' => 'amount']], ['amount']);

		$site = $declaration->siteAt(0);

		$this->assertSame('totals', $site->name);
		$this->assertSame(0, $site->index);
		$this->assertSame(['amount'], $site->propKeys);
		$this->assertSame(2, $declaration->siteAt(2)->index, 'Each index gets its own site.');
	}//end testAMetricsDeclarationPointsAtOneEntryAsASite()

	public function testAValidatedTimeseriesRequestKeepsItsParts(): void {
		$request = new ValidatedTimeseriesRequest(['status' => 'open'], 'amount', ['field' => '_created', 'interval' => 'month'], null);

		$this->assertSame(['status' => 'open'], $request->allowed);
		$this->assertSame('amount', $request->metricField);
		$this->assertSame(['field' => '_created', 'interval' => 'month'], $request->dateBucket);
		$this->assertNull($request->groupBy);
	}//end testAValidatedTimeseriesRequestKeepsItsParts()
}//end class
