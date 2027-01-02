<?php

/**
 * Tests for AggregationJoinAnnotationValidator: an aggregation's `join`, checked clause by clause.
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

use OCA\OpenRegister\Search\Service\Aggregation\AggregationJoinAnnotationValidator;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationSpecEntry;
use OCA\OpenRegister\Search\Service\Aggregation\JoinClause;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AggregationJoinAnnotationValidator::class)]
#[UsesClass(AggregationSpecEntry::class)]
#[UsesClass(JoinClause::class)]
#[UsesClass(AggregationQuery::class)]
#[UsesClass(AggregationQueryShape::class)]
class AggregationJoinAnnotationValidatorTest extends TestCase {

	/**
	 * The error codes for a spec with the given join, grouped by `status` unless the spec says otherwise.
	 *
	 * @param mixed                $join The join.
	 * @param array<string, mixed> $spec Spec options.
	 *
	 * @return array<int, string>
	 */
	private function codes(mixed $join, array $spec = ['groupBy' => ['field' => 'status']]): array {
		$entry = new AggregationSpecEntry('per-party', $spec + ['join' => $join]);
		$errors = (new AggregationJoinAnnotationValidator())->validate($entry, ['status', 'applicant']);

		return array_column($errors, 'code');
	}//end codes()

	/**
	 * A well-formed join.
	 *
	 * @return array<string, mixed>
	 */
	private function join(): array {
		return ['through' => 'party', 'on' => ['applicant' => 'uuid'], 'select' => ['name', ['field' => 'age', 'metric' => 'avg']]];
	}//end join()

	public function testASpecWithoutAJoinOrAWellFormedJoinHasNoErrors(): void {
		$validator = new AggregationJoinAnnotationValidator();

		$this->assertSame([], $validator->validate(new AggregationSpecEntry('plain', ['metric' => 'count']), []));
		$this->assertSame([], $this->codes($this->join()));
		$named = ['on' => 'Party.uuid', 'filter' => ['active' => true]] + $this->join();
		$this->assertSame([], $this->codes($named), 'A "Schema.column" on and a filter map pass.');
	}//end testASpecWithoutAJoinOrAWellFormedJoinHasNoErrors()

	public function testAJoinThatIsNotAnObjectIsMalformed(): void {
		$this->assertSame(['aggregation-join-malformed'], $this->codes('party'));
		$this->assertSame(['aggregation-join-malformed'], $this->codes(['party', 'uuid']));
	}//end testAJoinThatIsNotAnObjectIsMalformed()

	public function testEachClauseIsCheckedAndEveryFailureReported(): void {
		$this->assertSame(
			['aggregation-join-through-empty', 'aggregation-join-on-malformed', 'aggregation-join-select-empty', 'aggregation-join-filter-malformed'],
			$this->codes(['through' => '', 'on' => [], 'select' => [], 'where' => 'active'])
		);
	}//end testEachClauseIsCheckedAndEveryFailureReported()

	public function testAnOnFieldMustBeDeclaredOnTheParent(): void {
		$errors = (new AggregationJoinAnnotationValidator())->validate(
			new AggregationSpecEntry('per-party', ['groupBy' => ['status'], 'join' => ['on' => ['owner' => 'uuid']] + $this->join()]),
			['status']
		);

		$this->assertSame(['aggregation-join-on-field-unknown'], array_column($errors, 'code'));
		$this->assertStringContainsString('"owner"', $errors[0]['message']);
	}//end testAnOnFieldMustBeDeclaredOnTheParent()

	public function testEachUnusableSelectEntryIsReported(): void {
		$this->assertSame(
			['aggregation-join-select-malformed', 'aggregation-join-select-malformed'],
			$this->codes(['select' => ['name', '', ['metric' => 'avg']]] + $this->join())
		);
	}//end testEachUnusableSelectEntryIsReported()

	public function testAJoinNeedsAGroupBy(): void {
		$this->assertSame(['aggregation-join-requires-groupby'], $this->codes($this->join(), []));
	}//end testAJoinNeedsAGroupBy()
}//end class
