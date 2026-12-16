<?php

/**
 * OpenRegister RetentionEvaluator
 *
 * Orchestrator that maps a `(annotation, row, createdAt)` triple to the
 * row's effective retention duration, matched rule index, and absolute
 * expiry instant. First-match-wins across `retention.rules[]`, falling
 * back to `retention.default` when no rule matches.
 *
 * Used by:
 *   - `ArchivalRetentionTask` (cron) to decide which rows are past
 *     retention and queue them for deletion.
 *   - `ObjectEntity::jsonSerialize()` (via the renderer) to surface the
 *     `_retention` block on read so the UI can show *why* a row is kept.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/add-archival-annotation-support/tasks.md#task-4-2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Maps an archival annotation + a row + its creation timestamp to the
 * effective retention metadata for that row.
 *
 * Stateless apart from the injected logger; safe to instantiate per-call
 * in hot paths if needed (the cron re-uses one instance per run).
 *
 * @spec openspec/changes/add-archival-annotation-support/tasks.md#task-4
 */
final class RetentionEvaluator implements RetentionEvaluatorInterface {

	/**
	 * Where a retention term starts counting (`retention.countFrom`, #3552 item 3).
	 *
	 * `created` counts from the row's creation moment (the default, as before).
	 * The period ends count from the first moment after the period the row was
	 * created in: a Dutch selectielijst term runs from 1 January following the
	 * year of afhandeling, which `yearEnd` expresses.
	 *
	 * @var list<string>
	 */
	public const COUNT_FROM = ['created', 'monthEnd', 'quarterEnd', 'yearEnd'];


	/**
	 * Condition DSL evaluator used to match rules against a row.
	 *
	 * @var RetentionConditionEvaluator
	 */
	private RetentionConditionEvaluator $conditionEvaluator;

	/**
	 * Logger used for malformed-condition warnings.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param RetentionConditionEvaluator|null $conditionEvaluator Condition DSL evaluator (defaults to a fresh instance).
	 * @param LoggerInterface|null $logger Logger for malformed-condition warnings (defaults to NullLogger).
	 */
	public function __construct(
		?RetentionConditionEvaluator $conditionEvaluator = null,
		?LoggerInterface $logger = null,
	) {
		$this->conditionEvaluator = ($conditionEvaluator ?? new RetentionConditionEvaluator());
		$this->logger = ($logger ?? new NullLogger());

	}//end __construct()

	/**
	 * Compute the effective retention for a row.
	 *
	 * @param AnnotatedRow $subject The archival annotation, the row it is evaluated against and when the row was created.
	 *
	 * @return array{
	 *     effectiveRetention: string,
	 *     matchedRule: int|null,
	 *     expiresAt: string|null,
	 *     aggregationLevel?: string,
	 *     useRestriction?: array{type: string, description?: string},
	 *     temporalCoverage?: array{type: string, start: string, end?: string},
	 *     parties?: list<array{role: string, name: string, id?: string}>
	 * } Effective retention duration (ISO-8601), matched rule index (or null
	 *   when fallback to default), absolute expiry as ATOM-formatted string
	 *   (null when `retention.dateProperty` names a property the row leaves
	 *   empty: not due),
	 *   and the archival facts the schema declares, each present only when it
	 *   is established for THIS row.
	 *
	 * @throws InvalidArgumentException When the annotation has no usable retention.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 *
	 * @spec openspec/changes/add-archival-annotation-support/tasks.md#task-4
	 */
	#[\Override]
	public function evaluate(AnnotatedRow $subject): array {
		return $this->evaluated(subject: $subject);
	}//end evaluate()

	/**
	 * The effective retention of one annotated row, and the archival facts it establishes.
	 *
	 * @param AnnotatedRow $subject The annotation, the row and its creation moment.
	 *
	 * @return array<string, mixed> The evaluation, as {@see evaluate()} describes it.
	 *
	 * @throws InvalidArgumentException When the annotation has no usable retention.
	 */
	private function evaluated(AnnotatedRow $subject): array {
		[$annotation, $row, $createdAt] = [$subject->annotation, $subject->row, $subject->createdAt];
		$retention = $this->retentionBlock(annotation: $annotation);
		$matched = $this->firstMatchingRule(rules: ($retention['rules'] ?? []), row: $row);

		$matchedRule = null;
		$effectiveDur = $retention['default'];
		if ($matched !== null) {
			$matchedRule = $matched['index'];
			$effectiveDur = $matched['retention'];
		}

		$start     = $this->countStart(from: $createdAt, countFrom: ($retention['countFrom'] ?? 'created'));
		$expiresAt = $this->addDuration(createdAt: $start, duration: $effectiveDur)->format(DateTimeInterface::ATOM);
		if (array_key_exists('dateProperty', $retention) === true) {
			$expiresAt = $this->declaredExpiry(property: $retention['dateProperty'], row: $row);
		}

		$evaluation = ['effectiveRetention' => $effectiveDur, 'matchedRule' => $matchedRule, 'expiresAt' => $expiresAt];

		return array_merge($evaluation, $this->declaredFacts(annotation: $annotation, row: $row));
	}//end evaluated()

	/**
	 * The annotation's retention block, refused when it has no usable default.
	 *
	 * @param array<string, mixed> $annotation Full `x-openregister-archival` block.
	 *
	 * @return array<string, mixed> The retention block, its `default` a non-empty string.
	 *
	 * @throws InvalidArgumentException When the annotation has no usable retention.
	 */
	private function retentionBlock(array $annotation): array {
		$retention = ($annotation['retention'] ?? null);
		if (is_array($retention) === false) {
			throw new InvalidArgumentException(
				'RetentionEvaluator: annotation has no `retention` block; validate at schema-save time.'
			);
		}

		$default = ($retention['default'] ?? null);
		if (is_string($default) === false || $default === '') {
			throw new InvalidArgumentException(
				'RetentionEvaluator: annotation.retention.default is missing or not a string.'
			);
		}

		return $retention;
	}//end retentionBlock()

	/**
	 * The first rule whose condition matches the row.
	 *
	 * @param mixed                $rules The annotation's `retention.rules`.
	 * @param array<string, mixed> $row   Row data keyed by field name.
	 *
	 * @return array{index: int, retention: string}|null The matching rule, or null when none matches.
	 */
	private function firstMatchingRule(mixed $rules, array $row): ?array {
		if (is_array($rules) === false) {
			return null;
		}

		foreach ($rules as $index => $rule) {
			$usable = $this->usableRule(index: $index, rule: $rule);
			if ($this->usableAndMatching(rule: $usable, row: $row) === true) {
				return ['index' => (int)$index, 'retention' => $usable->retention];
			}
		}

		return null;
	}//end firstMatchingRule()

	/**
	 * Whether a rule is usable and its condition matches the row.
	 *
	 * @param IndexedRule|null     $rule The rule, null when it is unusable.
	 * @param array<string, mixed> $row  Row data keyed by field name.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true IndexedRule $rule
	 */
	private function usableAndMatching(?IndexedRule $rule, array $row): bool {
		return ($rule !== null && $this->conditionMatches(rule: $rule, row: $row) === true);
	}//end usableAndMatching()

	/**
	 * A rule with a string condition and a string retention, or null.
	 *
	 * A rule that is not an array, or lacks a string condition or retention, is
	 * skipped. A malformed condition is skipped with a warning: the cron must not
	 * crash on a single malformed rule (spec D-Scenario "Malformed condition" of
	 * the RetentionConditionEvaluator requirement).
	 *
	 * @param int|string $index The rule's index, for the warning.
	 * @param mixed      $rule  The rule.
	 *
	 * @return IndexedRule|null The usable rule, or null when it is skipped.
	 */
	private function usableRule(int|string $index, mixed $rule): ?IndexedRule {
		$condition = $this->ruleField(rule: $rule, field: 'condition');
		$ruleRet = $this->ruleField(rule: $rule, field: 'retention');
		if ($condition === null || $ruleRet === null) {
			return null;
		}

		return new IndexedRule(index: $index, condition: $condition, retention: $ruleRet);
	}//end usableRule()

	/**
	 * Whether a rule's condition matches the row; a malformed one is logged and does not.
	 *
	 * @param IndexedRule          $rule The rule: its index, for the warning, and its condition.
	 * @param array<string, mixed> $row  Row data keyed by field name.
	 *
	 * @return bool True when it matches.
	 */
	private function conditionMatches(IndexedRule $rule, array $row): bool {
		try {
			return $this->conditionEvaluator->evaluate($rule->condition, $row);
		} catch (InvalidArgumentException $error) {
			$this->logger->warning('Skipping malformed retention condition: ' . $error->getMessage(), ['rule_index' => $rule->index]);
			return false;
		}
	}//end conditionMatches()

	/**
	 * One string field of a rule, or null when the rule or the field is not usable.
	 *
	 * @param mixed  $rule  The rule.
	 * @param string $field The field name.
	 *
	 * @return string|null The field's value.
	 */
	private function ruleField(mixed $rule, string $field): string|null {
		if (is_array($rule) === false || is_string(($rule[$field] ?? null)) === false) {
			return null;
		}

		return $rule[$field];
	}//end ruleField()

	/**
	 * The archival facts the schema declares, resolved for this row.
	 *
	 * `aggregationLevel` and `useRestriction` are literals: the same for every
	 * row of the schema, which is what they are. `temporalCoverage` is not: it
	 * names date PROPERTIES, and the dates come off the row, so a schema says
	 * WHERE its records carry their period rather than asserting one period for
	 * all of them.
	 *
	 * A fact is returned only when it is established for this row. A declared
	 * temporalCoverage whose start property is missing or empty on this record
	 * yields nothing, so the export omits the element rather than emitting a
	 * half one. That matches how UnestablishedValues treats the rest of the
	 * block: present when established, absent otherwise.
	 *
	 * @param array<string, mixed> $annotation Full `x-openregister-archival` block.
	 * @param array<string, mixed> $row Row data keyed by field name.
	 *
	 * @return array<string, mixed> The established facts, keyed in the abstract English vocabulary.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-declare-the-archival-facts-mdto-asks-for
	 * @spec openspec/changes/archive/2026-11-30-archival-conformance/tasks.md#task-1.3
	 */
	private function declaredFacts(array $annotation, array $row): array {
		$level = ($annotation['aggregationLevel'] ?? null);
		if ($this->isText(value: $level) === false) {
			$level = null;
		}

		$facts = [
			'aggregationLevel' => $level,
			'useRestriction' => $this->useRestriction(restriction: ($annotation['useRestriction'] ?? null)),
			'temporalCoverage' => $this->coverageForRow(coverage: ($annotation['temporalCoverage'] ?? null), row: $row),
			'parties' => ArchivalParties::forRow(declared: ($annotation['parties'] ?? null), row: $row),
			'containment' => ArchivalContainment::forRow(declared: ($annotation['containment'] ?? null), row: $row),
		];

		return array_filter($facts, static fn (mixed $fact): bool => $fact !== null);
	}//end declaredFacts()

	/**
	 * The declared use restriction, its description kept only when it says something.
	 *
	 * @param mixed $restriction The annotation's `useRestriction` block.
	 *
	 * @return array{type: string, description?: string}|null The restriction, or null when none is declared.
	 */
	private function useRestriction(mixed $restriction): array|null {
		if (is_array($restriction) === false || is_string(($restriction['type'] ?? null)) === false) {
			return null;
		}

		$resolved = ['type' => $restriction['type']];
		if (is_string(($restriction['description'] ?? null)) === true && $restriction['description'] !== '') {
			$resolved['description'] = $restriction['description'];
		}

		return $resolved;
	}//end useRestriction()

	/**
	 * Read the declared temporal coverage off this row.
	 *
	 * @param mixed $coverage The annotation's `temporalCoverage` block.
	 * @param array<string, mixed> $row Row data keyed by field name.
	 *
	 * @return array{type: string, start: string, end?: string}|null The coverage, or null when this row does not carry it.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-declare-the-archival-facts-mdto-asks-for
	 */
	private function coverageForRow(mixed $coverage, array $row): array|null {
		if (is_array($coverage) === false) {
			return null;
		}

		$type = ($coverage['type'] ?? null);
		$start = $this->rowDate(row: $row, property: ($coverage['startProperty'] ?? null));
		if ($this->isText(value: $type) === false || $start === null) {
			return null;
		}

		$end = $this->rowDate(row: $row, property: ($coverage['endProperty'] ?? null));

		return array_filter(['type' => $type, 'start' => $start, 'end' => $end], static fn (mixed $value): bool => $value !== null);
	}//end coverageForRow()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty string.
	 */
	private function isText(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isText()

	/**
	 * Read a named property off the row as a date MDTO accepts.
	 *
	 * MDTO types both dekkingInTijd dates as a union of `gYear`, `gYearMonth`
	 * and `date`, so a timestamp is truncated to its date and anything else is
	 * refused rather than passed on to fail schema validation later.
	 *
	 * @param array<string, mixed> $row Row data keyed by field name.
	 * @param mixed $property The configured property name, if any.
	 *
	 * @return string|null The date, or null when the row does not carry a usable one.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-declare-the-archival-facts-mdto-asks-for
	 */
	private function rowDate(array $row, mixed $property): ?string {
		if ($this->isText(value: $property) === false) {
			return null;
		}

		$value = ($row[$property] ?? null);
		if ($this->isText(value: $value) === false) {
			return null;
		}

		if (preg_match('/^(\d{4}(?:-\d{2}(?:-\d{2})?)?)/', $value, $matches) !== 1) {
			return null;
		}

		return $matches[1];
	}//end rowDate()

	/**
	 * The destruction date an app computed and stored on the row, as ATOM, or null when there is none.
	 *
	 * With `retention.dateProperty` set, the app owns the date (dossiq derives
	 * `archiveActionDate` from the case result and its brondatum, ZGW zrc-021)
	 * and the platform adds no duration to `_created`. An empty or unparsable
	 * value means NOT DUE: a row whose date is unknown is never swept (#3552).
	 *
	 * @param mixed                $property The configured property name.
	 * @param array<string, mixed> $row      Row data keyed by field name.
	 *
	 * @return string|null The expiry, or null when the row carries no usable date.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-name-the-property-its-destruction-date-comes-from
	 */
	private function declaredExpiry(mixed $property, array $row): ?string {
		if ($this->isText(value: $property) === false) {
			return null;
		}

		// A calendar date or timestamp only: a relative phrase ("now",
		// "tomorrow") or blank text would parse as a moment that is due.
		$value = ($row[trim((string)$property)] ?? null);
		if (is_string($value) === false || preg_match('/^\s*\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		try {
			return (new DateTimeImmutable((string)$value))->format(DateTimeInterface::ATOM);
		} catch (Exception) {
			return null;
		}
	}//end declaredExpiry()

	/**
	 * The moment a term starts counting: the row's creation, or the first moment after its month, quarter or year.
	 *
	 * @param DateTimeInterface $from      The row's creation moment.
	 * @param mixed             $countFrom One of {@see self::COUNT_FROM}; anything else counts from creation.
	 *
	 * @return DateTimeInterface
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-retention-term-can-count-from-the-end-of-a-period-req-arc-cf-001
	 */
	private function countStart(DateTimeInterface $from, mixed $countFrom): DateTimeInterface {
		$at    = DateTimeImmutable::createFromInterface($from);
		$year  = (int)$at->format('Y');
		$month = (int)$at->format('n');

		return match ($countFrom) {
			'yearEnd' => $at->setDate($year + 1, 1, 1)->setTime(0, 0),
			'quarterEnd' => $at->setDate($year, (intdiv($month - 1, 3) + 1) * 3 + 1, 1)->setTime(0, 0),
			'monthEnd' => $at->setDate($year, $month + 1, 1)->setTime(0, 0),
			default => $at,
		};
	}//end countStart()

	/**
	 * Add an ISO-8601 duration to a datetime, returning a new immutable instance.
	 *
	 * @param DateTimeInterface $createdAt Source instant (typically the row's `_created`).
	 * @param string $duration ISO-8601 duration string.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws InvalidArgumentException When the duration cannot be parsed.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function addDuration(DateTimeInterface $createdAt, string $duration): DateTimeImmutable {
		try {
			$interval = new DateInterval($duration);
		} catch (Exception $error) {
			throw new InvalidArgumentException(
				sprintf('RetentionEvaluator: cannot parse duration "%s": %s', $duration, $error->getMessage())
			);
		}

		// Convert any DateTimeInterface to DateTimeImmutable for `->add()`.
		$immutable = DateTimeImmutable::createFromInterface($createdAt);

		return $immutable->add($interval);
	}//end addDuration()
}//end class
