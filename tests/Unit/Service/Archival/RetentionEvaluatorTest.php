<?php

/**
 * Unit tests for RetentionEvaluator.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-retentionevaluator-computes-effectiveretention-matchedrule-expiresat
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Archival\RetentionEvaluator;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Stringable;
use OCA\OpenRegister\Service\Archival\AnnotatedRow;

/**
 * Minimal in-test capturing logger.
 *
 * Replaces `Psr\Log\Test\CapturingLogger` which is not always available depending
 * on the psr/log version bundled with the project.
 */
final class CapturingLogger extends AbstractLogger {

	public array $records = [];

	public function log($level, string|Stringable $message, array $context = []): void {
		$this->records[] = ['level' => (string)$level, 'message' => (string)$message];
	}//end log()

	public function hasWarningThatContains(string $needle): bool {
		foreach ($this->records as $record) {
			if ($record['level'] === 'warning' && str_contains($record['message'], $needle)) {
				return true;
			}
		}

		return false;
	}//end hasWarningThatContains()
}//end class

final class RetentionEvaluatorTest extends TestCase {
	private function makeEvaluator(?CapturingLogger $logger = null): RetentionEvaluator {
		return new RetentionEvaluator(logger: ($logger ?? new NullLogger()));
	}//end makeEvaluator()

	private function created(): DateTimeImmutable {
		return new DateTimeImmutable('2026-01-01T00:00:00+00:00');
	}//end created()

	public function testDeclaredFactsAreResolvedForTheRow(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: [
				'retention' => ['default' => 'P30D'],
				'aggregationLevel' => 'Dossier',
				'useRestriction' => ['type' => 'Overig', 'description' => 'Lopend bezwaar'],
				'temporalCoverage' => [
					'type' => 'Looptijd',
					'startProperty' => 'startdatum',
					'endProperty' => 'einddatum',
				],
			],
				row: ['startdatum' => '2021-01-01', 'einddatum' => '2021-12-31T23:59:59+00:00'],
				createdAt: $this->created()
			)
		);

		self::assertSame('Dossier', $result['aggregationLevel']);
		self::assertSame(['type' => 'Overig', 'description' => 'Lopend bezwaar'], $result['useRestriction']);
		// The dates come off the ROW, and a timestamp is truncated to the date
		// union MDTO allows.
		self::assertSame(
			['type' => 'Looptijd', 'start' => '2021-01-01', 'end' => '2021-12-31'],
			$result['temporalCoverage']
		);
	}//end testDeclaredFactsAreResolvedForTheRow()

	public function testDeclaredPartiesAreReadOffTheRow(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: ['retention' => ['default' => 'P30D'], 'parties' => 'aanvrager'],
				row: ['aanvrager' => ['naam' => 'Gemeente Zuiddrecht', 'id' => 'org-1']],
				createdAt: $this->created()
			)
		);

		self::assertSame([['role' => 'aanvrager', 'name' => 'Gemeente Zuiddrecht', 'id' => 'org-1']], $result['parties']);
	}//end testDeclaredPartiesAreReadOffTheRow()

	/**
	 * @spec openspec/changes/archive/2026-11-30-archival-conformance/tasks.md#task-1.3
	 */
	public function testDeclaredContainmentListsThePartsOffTheRow(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: ['retention' => ['default' => 'P30D'], 'containment' => 'onderdelen'],
				row: ['onderdelen' => ['child-1', ['uuid' => 'child-2', 'naam' => 'Bijlage B']]],
				createdAt: $this->created()
			)
		);

		self::assertSame(
			['property' => 'onderdelen', 'parts' => [['id' => 'child-1'], ['id' => 'child-2', 'name' => 'Bijlage B']]],
			$result['containment']
		);
	}//end testDeclaredContainmentListsThePartsOffTheRow()

	public function testAnUndeclaredFactIsAbsent(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: ['retention' => ['default' => 'P30D']],
				row: [],
				createdAt: $this->created()
			)
		);

		self::assertArrayNotHasKey('aggregationLevel', $result);
		self::assertArrayNotHasKey('useRestriction', $result);
		self::assertArrayNotHasKey('temporalCoverage', $result);
		self::assertArrayNotHasKey('parties', $result);
		self::assertArrayNotHasKey('containment', $result);
	}//end testAnUndeclaredFactIsAbsent()

	public function testTemporalCoverageIsAbsentWhenTheRowDoesNotCarryTheProperty(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: [
				'retention' => ['default' => 'P30D'],
				'temporalCoverage' => ['type' => 'Looptijd', 'startProperty' => 'startdatum'],
			],
				row: ['iets anders' => 'x'],
				createdAt: $this->created()
			)
		);

		self::assertArrayNotHasKey('temporalCoverage', $result);
	}//end testTemporalCoverageIsAbsentWhenTheRowDoesNotCarryTheProperty()

	public function testTemporalCoverageDropsAnEndDateTheSchemaCannotUse(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: [
				'retention' => ['default' => 'P30D'],
				'temporalCoverage' => [
					'type' => 'Looptijd',
					'startProperty' => 'startdatum',
					'endProperty' => 'einddatum',
				],
			],
				row: ['startdatum' => '2021', 'einddatum' => 'onbekend'],
				createdAt: $this->created()
			)
		);

		self::assertSame(['type' => 'Looptijd', 'start' => '2021'], $result['temporalCoverage']);
	}//end testTemporalCoverageDropsAnEndDateTheSchemaCannotUse()

	public function testFirstMatchingRuleWins(): void {
		$evaluator = $this->makeEvaluator();
		$result = $evaluator->evaluate(
			subject: new AnnotatedRow(
				annotation: [
				'retention' => [
					'default' => 'P30D',
					'rules' => [
						['condition' => 'statusCode < 400', 'retention' => 'PT1H'],
						['condition' => 'statusCode >= 400', 'retention' => 'P30D'],
					],
				],
			],
				row: ['statusCode' => 200],
				createdAt: $this->created()
			)
		);

		self::assertSame('PT1H', $result['effectiveRetention']);
		self::assertSame(0, $result['matchedRule']);
		self::assertSame('2026-01-01T01:00:00+00:00', $result['expiresAt']);
	}//end testFirstMatchingRuleWins()

	public function testFallsBackToDefaultWhenNoRuleMatches(): void {
		$evaluator = $this->makeEvaluator();
		$result = $evaluator->evaluate(
			subject: new AnnotatedRow(
				annotation: [
				'retention' => [
					'default' => 'P30D',
					'rules' => [
						['condition' => 'statusCode < 400', 'retention' => 'PT1H'],
					],
				],
			],
				row: ['statusCode' => 500],
				createdAt: $this->created()
			)
		);

		self::assertSame('P30D', $result['effectiveRetention']);
		self::assertNull($result['matchedRule']);
		self::assertSame('2026-01-31T00:00:00+00:00', $result['expiresAt']);
	}//end testFallsBackToDefaultWhenNoRuleMatches()

	public function testSecondRuleMatchesWhenFirstDoesNot(): void {
		$evaluator = $this->makeEvaluator();
		$result = $evaluator->evaluate(
			subject: new AnnotatedRow(
				annotation: [
				'retention' => [
					'default' => 'P30D',
					'rules' => [
						['condition' => 'statusCode < 400', 'retention' => 'PT1H'],
						['condition' => 'statusCode >= 400', 'retention' => 'P7D'],
					],
				],
			],
				row: ['statusCode' => 500],
				createdAt: $this->created()
			)
		);

		self::assertSame('P7D', $result['effectiveRetention']);
		self::assertSame(1, $result['matchedRule']);
	}//end testSecondRuleMatchesWhenFirstDoesNot()

	public function testMalformedConditionIsLoggedAndSkippedNotCrashing(): void {
		$logger = new CapturingLogger();
		$evaluator = $this->makeEvaluator($logger);

		$result = $evaluator->evaluate(
			subject: new AnnotatedRow(
				annotation: [
				'retention' => [
					'default' => 'P30D',
					'rules' => [
						['condition' => 'this is not a condition', 'retention' => 'PT1H'],
						['condition' => 'statusCode < 400', 'retention' => 'P1D'],
					],
				],
			],
				row: ['statusCode' => 200],
				createdAt: $this->created()
			)
		);

		// Falls through to the second rule (which is well-formed and matches).
		self::assertSame('P1D', $result['effectiveRetention']);
		self::assertSame(1, $result['matchedRule']);
		self::assertTrue($logger->hasWarningThatContains('Malformed retention condition'));
	}//end testMalformedConditionIsLoggedAndSkippedNotCrashing()

	public function testAnnotationWithoutRetentionThrows(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: [],
				row: [],
				createdAt: $this->created()
			)
		);
	}//end testAnnotationWithoutRetentionThrows()

	public function testAnnotationWithoutDefaultThrows(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: ['retention' => ['rules' => []]],
				row: [],
				createdAt: $this->created()
			)
		);
	}//end testAnnotationWithoutDefaultThrows()

	public function testEmptyRulesFallsBackToDefault(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: ['retention' => ['default' => 'PT1H']],
				row: [],
				createdAt: $this->created()
			)
		);

		self::assertSame('PT1H', $result['effectiveRetention']);
		self::assertNull($result['matchedRule']);
		self::assertSame('2026-01-01T01:00:00+00:00', $result['expiresAt']);
	}//end testEmptyRulesFallsBackToDefault()
	/**
	 * #3552: with `dateProperty` the destruction date is the row's own, not `_created` + duration.
	 */
	public function testADatePropertyIsTheExpiry(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: ['retention' => ['default' => 'P10Y', 'dateProperty' => 'archiveActionDate']],
				row: ['archiveActionDate' => '2031-01-01'],
				createdAt: $this->created()
			)
		);

		self::assertSame('2031-01-01T00:00:00+00:00', $result['expiresAt']);
		self::assertSame('P10Y', $result['effectiveRetention']);
	}//end testADatePropertyIsTheExpiry()

	/**
	 * #3552: a row that leaves the named property empty is NOT DUE, never due now.
	 */
	public function testAnEmptyOrUnusableDatePropertyIsNotDue(): void {
		foreach ([[], ['archiveActionDate' => null], ['archiveActionDate' => ''], ['archiveActionDate' => '  '], ['archiveActionDate' => 'now'], ['archiveActionDate' => 'tomorrow']] as $row) {
			$result = $this->makeEvaluator()->evaluate(
				subject: new AnnotatedRow(
					annotation: ['retention' => ['default' => 'P10Y', 'dateProperty' => 'archiveActionDate']],
					row: $row,
					createdAt: $this->created()
				)
			);

			self::assertNull($result['expiresAt'], 'row '.json_encode($row).' must not be due');
		}
	}//end testAnEmptyOrUnusableDatePropertyIsNotDue()

	/**
	 * Without `dateProperty` nothing changes: `_created` + the duration.
	 */
	public function testWithoutADatePropertyTheExpiryIsCreatedPlusTheDuration(): void {
		$result = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(annotation: ['retention' => ['default' => 'P1Y']], row: ['archiveActionDate' => '2031-01-01'], createdAt: $this->created())
		);

		self::assertSame('2027-01-01T00:00:00+00:00', $result['expiresAt']);
	}//end testWithoutADatePropertyTheExpiryIsCreatedPlusTheDuration()

	/**
	 * #3552 item 3: a term counts from the creation moment, or from the first
	 * moment after the month, quarter or year the row was created in.
	 *
	 * @return void
	 */
	public function testATermCanCountFromTheEndOfAPeriod(): void {
		$created  = new DateTimeImmutable('2026-05-14T10:30:00+00:00');
		$expected = [
			'created' => '2036-05-14T10:30:00+00:00',
			'monthEnd' => '2036-06-01T00:00:00+00:00',
			'quarterEnd' => '2036-07-01T00:00:00+00:00',
			'yearEnd' => '2037-01-01T00:00:00+00:00',
		];
		foreach ($expected as $countFrom => $expiresAt) {
			$result = $this->makeEvaluator()->evaluate(
				subject: new AnnotatedRow(annotation: ['retention' => ['default' => 'P10Y', 'countFrom' => $countFrom]], row: [], createdAt: $created)
			);
			self::assertSame($expiresAt, $result['expiresAt'], $countFrom);
		}

		$december = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(
				annotation: ['retention' => ['default' => 'P1Y', 'countFrom' => 'quarterEnd']],
				row: [],
				createdAt: new DateTimeImmutable('2026-12-31T23:59:00+00:00')
			)
		);
		self::assertSame('2028-01-01T00:00:00+00:00', $december['expiresAt']);

		$plain = $this->makeEvaluator()->evaluate(
			subject: new AnnotatedRow(annotation: ['retention' => ['default' => 'P10Y']], row: [], createdAt: $created)
		);
		self::assertSame('2036-05-14T10:30:00+00:00', $plain['expiresAt']);
	}//end testATermCanCountFromTheEndOfAPeriod()
}//end class
