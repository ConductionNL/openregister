<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Replays every `created` filter in the fleet through today's matcher and
 * through the two comparisons #12241 weighs (notification-created-filter-
 * type-aware-comparison, task 1).
 *
 * The census is `tests/fixtures/notifications/created-filter-census-2026-12-09.json`:
 * each `created` `trigger.filter` in the apps' `lib/Settings/**` on their
 * development branch that day. Objects are built from the filter's own
 * values, a value beside them, an empty string, null and a missing field.
 *
 * - A strict comparison (`===`, a missing field is null) changes what five
 *   rules select: they are named here, so none changes silently.
 * - A type-aware comparison (the declared type, else the filter value's type;
 *   a string field reads a missing or null value as '') changes nothing.
 * - Two learniq rules use the scheduled map shape; the created path evaluates
 *   it with the scheduled evaluator (before #12241 task 2.3 they matched nothing).
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTriggerMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\FilterValueComparison::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterClause::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterDates::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterParser::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterPosition::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget::class)]
final class CreatedFilterCensusReplayTest extends TestCase {

	private const CENSUS = __DIR__ . '/../../../fixtures/notifications/created-filter-census-2026-12-09.json';

	private const MISSING = "\0missing";

	/**
	 * The rules whose selection a strict comparison changes, and how.
	 */
	private const STRICT_CHANGES = [
		'dossiq case caseHandoffIntake'                  => 'starts matching a missing or null field',
		'dossiq termijnGebeurtenis termResumedAfterPause' => 'starts matching a missing or null field',
		'filinq signerRecord signingRequested'           => 'stops matching a missing or null field',
		'shillinq Contract handoffReceived'              => 'starts matching a missing or null field',
		'shillinq ARInvoice handoffReceived'             => 'starts matching a missing or null field',
	];

	/**
	 * @return list<array{repo: string, file: string, schema: string, rule: string, filter: array<string, mixed>, properties: list<array{field: ?string, type: ?string}>}>
	 */
	private static function census(): array {
		return json_decode((string)file_get_contents(self::CENSUS), true, flags: JSON_THROW_ON_ERROR)['entries'];
	}

	public function testTheCensusIsRead(): void {
		$this->assertGreaterThanOrEqual(20, count(self::census()));
	}

	public function testOnlyTheNamedRulesChangeUnderAStrictComparison(): void {
		$changed = [];
		foreach (self::census() as $entry) {
			foreach ($this->objects(filter: $entry['filter']) as $object) {
				$today  = $this->today(filter: $entry['filter'], object: $object);
				$strict = $this->strict(filter: $entry['filter'], object: $object);
				if ($today === $strict) {
					continue;
				}

				$this->assertContains($this->fieldValue(filter: $entry['filter'], object: $object), [self::MISSING, null], 'only a missing or null field differs');
				$changed[$entry['repo'] . ' ' . $entry['schema'] . ' ' . $entry['rule']] = $strict === true
					? 'starts matching a missing or null field'
					: 'stops matching a missing or null field';
			}
		}

		ksort($changed);
		$expected = self::STRICT_CHANGES;
		ksort($expected);
		$this->assertSame($expected, $changed);
	}

	public function testNoRuleChangesUnderATypeAwareComparison(): void {
		$differ = [];
		foreach (self::census() as $entry) {
			$type = ($entry['properties'][0]['type'] ?? null);
			$types = ($type === null) ? [] : [(string)$entry['properties'][0]['field'] => $type];
			foreach ($this->objects(filter: $entry['filter']) as $object) {
				// The matcher with the declared types is the shipped type-aware comparison.
				if ($this->today(filter: $entry['filter'], object: $object) !== $this->today(filter: $entry['filter'], object: $object, types: $types)
					|| $this->today(filter: $entry['filter'], object: $object) !== $this->typeAware(filter: $entry['filter'], object: $object, type: $type)
				) {
					$differ[] = $entry['repo'] . ' ' . $entry['rule'] . ' on ' . json_encode($object);
				}
			}
		}

		$this->assertSame([], $differ);
	}

	public function testTheMapShapedRulesSelectWhatTheyDeclare(): void {
		$mapShaped = array_values(array_filter(self::census(), static fn (array $entry): bool => isset($entry['filter']['field']) === false));

		$this->assertSame(['learniq selfSignedUp', 'learniq signUpRequested'], array_map(static fn (array $entry): string => $entry['repo'] . ' ' . $entry['rule'], $mapShaped));
		foreach ($mapShaped as $entry) {
			$this->assertTrue($this->today(filter: $entry['filter'], object: $entry['filter']), 'an object equal to the map matches');
			$this->assertFalse($this->today(filter: $entry['filter'], object: ['source' => 'admin'] + $entry['filter']), 'an object created by someone else does not');
		}
	}

	/**
	 * Objects to replay one filter over: its own values, a value beside them, '' , null and a missing field.
	 *
	 * @param array<string, mixed> $filter The filter.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function objects(array $filter): array {
		$field = $filter['field'] ?? null;
		if (is_string($field) === false || $field === '') {
			return [[]];
		}

		$values = (isset($filter['values']) === true && is_array($filter['values']) === true) ? $filter['values'] : [($filter['value'] ?? '')];
		$objects = [[]];
		foreach ([...$values, 'something else', '', null] as $value) {
			$objects[] = [$field => $value];
		}

		return $objects;
	}

	/**
	 * Today's verdict, from the matcher itself.
	 *
	 * @param array<string, mixed> $filter The filter.
	 * @param array<string, mixed> $object The created object's data.
	 * @param array<string, string> $types Declared property types.
	 */
	private function today(array $filter, array $object, array $types = []): bool {
		$matcher = new NotificationTriggerMatcher(trigger: 'created', context: ['_data' => $object, '_types' => $types]);

		return $matcher->matches(['type' => 'created', 'filter' => $filter]);
	}

	/**
	 * A strict verdict: `===`, a missing field is null.
	 *
	 * @param array<string, mixed> $filter The filter.
	 * @param array<string, mixed> $object The created object's data.
	 */
	private function strict(array $filter, array $object): bool {
		$field = (string)($filter['field'] ?? '');
		if ($field === '') {
			return false;
		}

		$actual   = ($object[$field] ?? null);
		$operator = (string)($filter['operator'] ?? 'equals');
		if ($operator === 'in' || $operator === 'notIn') {
			return in_array($actual, (array)($filter['values'] ?? []), true) === ($operator === 'in');
		}

		return $actual === ($filter['value'] ?? '');
	}

	/**
	 * A type-aware verdict: both sides read as the field's declared type; a
	 * string (or undeclared) field reads a missing or null value as ''.
	 *
	 * @param array<string, mixed> $filter The filter.
	 * @param array<string, mixed> $object The created object's data.
	 * @param string|null          $type   The declared JSON Schema type.
	 */
	private function typeAware(array $filter, array $object, ?string $type): bool {
		$field = (string)($filter['field'] ?? '');
		if ($field === '') {
			return false;
		}

		// An undeclared field takes its type from the filter value.
		$type ??= match (true) {
			is_bool($filter['value'] ?? null) === true    => 'boolean',
			is_int($filter['value'] ?? null) === true,
			is_float($filter['value'] ?? null) === true   => 'number',
			default                                        => 'string',
		};
		$read = static function (mixed $value) use ($type): mixed {
			return match ($type) {
				'integer', 'number' => is_numeric($value) === true ? (float)$value : null,
				'boolean'           => is_bool($value) === true ? $value : null,
				default             => is_scalar($value) === true ? (string)$value : '',
			};
		};
		$actual   = $read($object[$field] ?? null);
		$operator = (string)($filter['operator'] ?? 'equals');
		if ($operator === 'in' || $operator === 'notIn') {
			return in_array($actual, array_map($read, (array)($filter['values'] ?? [])), true) === ($operator === 'in');
		}

		return $actual === $read($filter['value'] ?? '');
	}

	/**
	 * The object's value for the filter's field, or MISSING.
	 *
	 * @param array<string, mixed> $filter The filter.
	 * @param array<string, mixed> $object The created object's data.
	 */
	private function fieldValue(array $filter, array $object): mixed {
		$field = (string)($filter['field'] ?? '');

		return array_key_exists($field, $object) === true ? $object[$field] : self::MISSING;
	}
}
