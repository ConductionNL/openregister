<?php

/**
 * OpenRegister ArchivalRuleValidator
 *
 * Validation of one condition-based rule under
 * `x-openregister-archival.retention.rules`: its keys, its non-empty
 * `condition`, its ISO-8601 `retention` and its optional `reason`.
 * ArchivalAnnotationValidator runs it for every rule the annotation lists.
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
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-archivalannotationvalidator-rejects-malformed-retention-declarations
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#scenario-non-iso-8601-retention-default-is-rejected
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateInterval;
use Exception;

/**
 * Pure validation of a single `x-openregister-archival` retention rule.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final class ArchivalRuleValidator {

	/**
	 * Allowed keys under each rule.
	 *
	 * @var array<int, string>
	 */
	private const ALLOWED_RULE_KEYS = ['condition', 'retention', 'reason'];

	/**
	 * Message formats of the rule findings that name only the rule index, by code.
	 *
	 * @var array<string, string>
	 */
	private const RULE_MESSAGES = [
		'archival-rule-not-object' => 'x-openregister-archival.retention.rules[%d] must be an object.',
		'archival-rule-condition-not-string' => 'x-openregister-archival.retention.rules[%d].condition must be a non-empty string.',
		'archival-rule-condition-empty' => 'x-openregister-archival.retention.rules[%d].condition must not be empty.',
		'archival-rule-retention-missing' => 'x-openregister-archival.retention.rules[%d].retention is required (ISO-8601 duration).',
		'archival-rule-reason-not-string' => 'x-openregister-archival.retention.rules[%d].reason must be a string when present.',
	];

	/**
	 * Validate a single rule entry: its keys, condition, retention and reason, in that order.
	 *
	 * @param int   $index Zero-based rule index for error messages.
	 * @param mixed $rule  Raw rule value.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function validate(int $index, mixed $rule): array {
		if (is_array($rule) === false) {
			return [$this->ruleFinding(index: $index, code: 'archival-rule-not-object')];
		}

		return array_merge(
			$this->unknownRuleKeys(index: $index, rule: $rule),
			$this->ruleConditionFindings(index: $index, rule: $rule),
			$this->ruleRetentionFindings(index: $index, rule: $rule),
			$this->ruleReasonFindings(index: $index, rule: $rule)
		);
	}//end validate()

	/**
	 * Reject unknown keys under a rule.
	 *
	 * @param int                  $index Zero-based rule index.
	 * @param array<string, mixed> $rule  The rule.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function unknownRuleKeys(int $index, array $rule): array {
		$errors = [];
		$keys   = array_map(static fn (int|string $key): string => (string)$key, array_keys($rule));
		foreach (array_values(array_diff($keys, self::ALLOWED_RULE_KEYS)) as $key) {
			$errors[] = $this->unknownKeyError(index: $index, key: $key);
		}

		return $errors;
	}//end unknownRuleKeys()

	/**
	 * The error for one key a retention rule may not carry.
	 *
	 * @param int    $index The rule's position in the rules list.
	 * @param string $key   The unknown key.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private function unknownKeyError(int $index, string $key): array {
		return [
			'code' => 'archival-rule-unknown-key',
			'message' => sprintf(
				'x-openregister-archival.retention.rules[%d] contains unknown key "%s". Allowed: %s.',
				$index,
				$key,
				implode(', ', self::ALLOWED_RULE_KEYS)
			),
		];
	}//end unknownKeyError()

	/**
	 * A rule's `condition` MUST be a non-empty string.
	 *
	 * @param int                  $index Zero-based rule index.
	 * @param array<string, mixed> $rule  The rule.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function ruleConditionFindings(int $index, array $rule): array {
		$condition = ($rule['condition'] ?? null);
		if (is_string($condition) === false) {
			return [$this->ruleFinding(index: $index, code: 'archival-rule-condition-not-string')];
		}

		if (trim($condition) === '') {
			return [$this->ruleFinding(index: $index, code: 'archival-rule-condition-empty')];
		}

		return [];
	}//end ruleConditionFindings()

	/**
	 * A rule's `retention` MUST be a parseable ISO-8601 duration.
	 *
	 * @param int                  $index Zero-based rule index.
	 * @param array<string, mixed> $rule  The rule.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function ruleRetentionFindings(int $index, array $rule): array {
		if (isset($rule['retention']) === false) {
			return [$this->ruleFinding(index: $index, code: 'archival-rule-retention-missing')];
		}

		if ($this->isIsoDuration(value: $rule['retention']) === false) {
			return [$this->malformedRuleRetention(index: $index, value: $rule['retention'])];
		}

		return [];
	}//end ruleRetentionFindings()

	/**
	 * The finding for a rule `retention` that is not an ISO-8601 duration.
	 *
	 * @param int   $index Zero-based rule index.
	 * @param mixed $value The declared retention.
	 *
	 * @return array{code: string, message: string}
	 */
	private function malformedRuleRetention(int $index, mixed $value): array {
		return [
			'code' => 'archival-rule-retention-malformed',
			'message' => sprintf(
				'x-openregister-archival.retention.rules[%d].retention "%s" is not a valid ISO-8601 duration.',
				$index,
				(string)$value
			),
		];
	}//end malformedRuleRetention()

	/**
	 * A rule's `reason` is optional; if present it MUST be a string.
	 *
	 * @param int                  $index Zero-based rule index.
	 * @param array<string, mixed> $rule  The rule.
	 *
	 * @return array<int, array{code: string, message: string}>
	 */
	private function ruleReasonFindings(int $index, array $rule): array {
		if (isset($rule['reason']) === true && is_string($rule['reason']) === false) {
			return [$this->ruleFinding(index: $index, code: 'archival-rule-reason-not-string')];
		}

		return [];
	}//end ruleReasonFindings()

	/**
	 * A rule finding whose message names nothing but the rule index.
	 *
	 * @param int    $index Zero-based rule index.
	 * @param string $code  A key of RULE_MESSAGES.
	 *
	 * @return array{code: string, message: string}
	 */
	private function ruleFinding(int $index, string $code): array {
		return [
			'code' => $code,
			'message' => sprintf(self::RULE_MESSAGES[$code], $index),
		];
	}//end ruleFinding()

	/**
	 * Return true when $value is a string parseable as ISO-8601 duration.
	 *
	 * The retention default and every rule's retention use this one check.
	 *
	 * Delegates to PHP's `\DateInterval` constructor which accepts the
	 * full ISO-8601 grammar (P[n]Y[n]M[n]DT[n]H[n]M[n]S). Rejects empty
	 * strings and non-string types up-front so the constructor only sees
	 * shape-positive input.
	 *
	 * @param mixed $value Candidate value.
	 *
	 * @return bool True when the value parses as a duration.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#scenario-non-iso-8601-retention-default-is-rejected
	 */
	public function isIsoDuration(mixed $value): bool {
		if (is_string($value) === false || $value === '') {
			return false;
		}

		try {
			new DateInterval($value);
			return true;
		} catch (Exception $unused) {
			return false;
		}

	}//end isIsoDuration()
}//end class
