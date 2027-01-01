<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterParser;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/LegacyScheduledFilterEvaluator.php';

/**
 * Replays every scheduled filter in the fleet against the parser and evaluator
 * (notification-scheduled-filter-grammar task 6.1).
 *
 * The census is `tests/fixtures/notifications/scheduled-filter-census-2026-12-05.json`:
 * each scheduled `trigger.filter` in the apps' `lib/Settings/**` on that day.
 * Every entry must parse. Every entry the evaluator from before the change
 * could run (scalars and the operators equals, notEquals, withinNext and
 * olderThan, no list and no combinator) must select exactly the same objects
 * today, over objects built from the filter's own values, values beside them,
 * null, a missing field and dates around now, except where the type-aware
 * comparison of notification-created-filter-type-aware-comparison (9 Dec 2026,
 * task 2.1) reads a value differently from `===`: those rules are named.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterParser::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterClause::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterDates::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterOperands::class)]
final class ScheduledFilterCensusReplayTest extends TestCase {

	private const CENSUS = __DIR__ . '/../../../fixtures/notifications/scheduled-filter-census-2026-12-05.json';

	private const LEGACY_OPERATORS = ['equals', 'notEquals', 'withinNext', 'olderThan'];

	private const MISSING = "\0missing";

	/**
	 * @return list<array{repo: string, file: string, schema: string, rule: string, filter: mixed}>
	 */
	private static function census(): array {
		return json_decode((string)file_get_contents(self::CENSUS), true, flags: JSON_THROW_ON_ERROR)['entries'];
	}

	public function testEveryFleetFilterParses(): void {
		$parser   = new ScheduledFilterParser();
		$rejected = [];
		foreach (self::census() as $entry) {
			$result = $parser->parse(is_array($entry['filter']) === true ? $entry['filter'] : ['filter' => $entry['filter']], $entry['rule']);
			if ($result['errors'] !== []) {
				$rejected[] = $entry['repo'] . ' ' . $entry['file'] . ' ' . $entry['rule'] . ': ' . json_encode($result['errors']);
			}
		}

		$this->assertGreaterThan(100, count(self::census()), 'the census is read');
		$this->assertSame([], $rejected, 'every scheduled filter in the fleet parses');
	}

	public function testTheDecideskBareListsAndTheShillinqCombinatorsAreExecutable(): void {
		$bareLists    = 0;
		$combinators  = 0;
		$parser       = new ScheduledFilterParser();
		foreach (self::census() as $entry) {
			$filter = $entry['filter'];
			if ($entry['repo'] === 'decidesk' && array_filter($filter, static fn ($spec): bool => is_array($spec) === true && array_is_list($spec) === true) !== []) {
				$bareLists++;
				$this->assertNotNull($parser->parse($filter, $entry['rule'])['ast'], $entry['rule']);
			}

			if ($entry['repo'] === 'shillinq' && (isset($filter['all']) === true || isset($filter['any']) === true)) {
				$combinators++;
				$this->assertNotNull($parser->parse($filter, $entry['rule'])['ast'], $entry['rule']);
			}
		}

		$this->assertGreaterThanOrEqual(18, $bareLists, 'the decidesk rules with a bare list');
		$this->assertGreaterThanOrEqual(4, $combinators, 'the shillinq rules with all/any');
	}

	public function testEveryFilterTheOldEvaluatorRanSelectsTheSameObjects(): void {
		$now      = new DateTimeImmutable('2026-12-05T12:00:00+00:00');
		$legacy   = new LegacyScheduledFilterEvaluator();
		$current  = new ScheduledFilterEvaluator();
		$replayed = 0;
		$differ   = [];
		$changed  = [];
		$matched  = 0;
		$compared = 0;
		foreach (self::census() as $entry) {
			if ($this->legacyRan(filter: $entry['filter']) === false) {
				continue;
			}

			$replayed++;
			foreach ($this->objects(filter: $entry['filter'], now: $now) as $object) {
				$before = $legacy->matches($object, $entry['filter'], $now);
				$after  = $current->matchesTarget($entry['filter'], new ScheduledFilterTarget(objectData: $object, now: $now));
				$matched += (int)$before;
				$compared++;
				if ($before === $after) {
					continue;
				}

				if ($this->typeAwareReading(filter: $entry['filter'], object: $object) === true) {
					$changed[$entry['repo'] . ' ' . $entry['rule']] = true;
					continue;
				}

				$differ[] = $entry['repo'] . ' ' . $entry['rule'] . ' on ' . json_encode($object) . ': before ' . var_export($before, true) . ', after ' . var_export($after, true);
			}
		}

		$this->assertGreaterThanOrEqual(49, $replayed, 'the entries the old evaluator could run');
		$this->assertGreaterThan(0, $matched, 'some objects match, so the comparison is not all misses');
		$this->assertGreaterThan($matched, $compared, 'some objects do not match either');
		$this->assertSame([], array_slice($differ, 0, 20), 'today\'s evaluator selects what the old one did, apart from the type-aware reading');

		// The rules the type-aware comparison changes on these objects: a `true`
		// filter value now matches 1 and '1', a `false` one 0, '' and a missing
		// or null field (both sides compare as text when one is not a boolean).
		$changed = array_keys($changed);
		sort($changed);
		$this->assertSame(
			[
				'decidesk herbenoemingsrappel3Maanden',
				'decidesk herbenoemingsrappel6Maanden',
				'decidesk urgentRatificationDue',
				'decidiq herbenoemingsrappel3Maanden',
				'decidiq herbenoemingsrappel6Maanden',
				'decidiq urgentRatificationDue',
				'learniq dueReminder',
				'learniq overdue',
				'learniq reminder',
				'shillinq filingDeadlineApproaching',
				'shillinq onOverdue',
				'shillinq onProfileEndingSoon',
			],
			$changed,
			'every rule whose selection the type-aware comparison changes is named'
		);
	}

	/**
	 * Whether the type-aware comparison reads one of the object's values against
	 * an equality entry of the filter differently from `===`.
	 *
	 * @param array<string, mixed> $filter The filter.
	 * @param array<string, mixed> $object The object.
	 */
	private function typeAwareReading(array $filter, array $object): bool {
		$comparison = new FilterValueComparison();
		foreach ($filter as $field => $spec) {
			if (is_array($spec) === true && in_array($spec['operator'] ?? null, ['equals', 'notEquals'], true) === false) {
				continue;
			}

			$value  = is_array($spec) === true ? ($spec['value'] ?? null) : $spec;
			$actual = ($object[$field] ?? null);
			if (is_array($value) === false
				&& is_array($actual) === false
				&& $comparison->same(read: ['actual' => $actual, 'type' => $comparison->typeOf(value: $value)], expected: $value) !== ($actual === $value)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the old evaluator could run a filter: scalars and its four operators, no list, no combinator.
	 *
	 * @param mixed $filter The filter.
	 */
	private function legacyRan(mixed $filter): bool {
		if (is_array($filter) === false || $filter === [] || isset($filter['all']) === true || isset($filter['any']) === true) {
			return false;
		}

		foreach ($filter as $spec) {
			if (is_array($spec) === false) {
				continue;
			}

			if (in_array($spec['operator'] ?? null, self::LEGACY_OPERATORS, true) === false) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Objects over the filter's fields: every combination of the candidate values of each field.
	 *
	 * @param array<string, mixed> $filter The filter.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function objects(array $filter, DateTimeImmutable $now): array {
		$objects = [[]];
		foreach ($filter as $field => $spec) {
			$next = [];
			foreach ($this->candidates(spec: $spec, now: $now) as $value) {
				foreach ($objects as $object) {
					if ($value !== self::MISSING) {
						$object[$field] = $value;
					}

					$next[] = $object;
				}
			}

			$objects = array_slice($next, 0, 4000);
		}

		return $objects;
	}

	/**
	 * Values for one field: the filter's own value, its neighbours, null, missing and dates around now.
	 *
	 * @param mixed $spec The filter entry.
	 *
	 * @return list<mixed>
	 */
	private function candidates(mixed $spec, DateTimeImmutable $now): array {
		$value = is_array($spec) === true ? ($spec['value'] ?? null) : $spec;
		$values = [$value, null, self::MISSING, 'other', '', 0, 1, true, false];
		if (is_string($value) === true) {
			$values[] = strtoupper($value);
			$values[] = $value . ' ';
		}

		if (is_int($value) === true) {
			$values[] = (string)$value;
			$values[] = $value + 1;
		}

		foreach (['-PT1H', '+PT1H', '-P2D', '+P2D', '-P8D', '+P8D', '-P40D', '+P40D', '-P400D', '+P400D'] as $offset) {
			$interval = new \DateInterval(substr($offset, 1));
			$date     = $offset[0] === '-' ? $now->sub($interval) : $now->add($interval);
			$values[] = $date->format(DATE_ATOM);
			$values[] = $date->format('Y-m-d');
		}

		return $values;
	}
}
