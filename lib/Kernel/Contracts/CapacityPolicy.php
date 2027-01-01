<?php

/**
 * CapacityPolicy
 *
 * Which decision and ground each capacity suggests (REQ-DKP-001).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The organisation's capacity policy: per capacity a suggested decision and a ground.
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
 */
final class CapacityPolicy {

	/**
	 * A person acting in public office.
	 *
	 * @var string
	 */
	public const PUBLIC_OFFICE = 'public-office';

	/**
	 * A person acting in a professional role.
	 *
	 * @var string
	 */
	public const PROFESSIONAL = 'professional';

	/**
	 * A private person.
	 *
	 * @var string
	 */
	public const PRIVATE = 'private';

	/**
	 * Nothing tells.
	 *
	 * @var string
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * The capacities.
	 *
	 * @var list<string>
	 */
	public const CAPACITIES = [self::PUBLIC_OFFICE, self::PROFESSIONAL, self::PRIVATE, self::UNKNOWN];

	/**
	 * The shipped default: public office is released, everything else withheld under 5.1.2e.
	 *
	 * @var array<string, array{decision: string, ground: string|null}>
	 */
	public const DEFAULT = [
		self::PUBLIC_OFFICE => ['decision' => 'release', 'ground' => null],
		self::PROFESSIONAL  => ['decision' => 'withhold', 'ground' => '5.1.2e'],
		self::PRIVATE       => ['decision' => 'withhold', 'ground' => '5.1.2e'],
		self::UNKNOWN       => ['decision' => 'withhold', 'ground' => '5.1.2e'],
	];

	/**
	 * Constructor.
	 *
	 * @param array<string, array{decision: string, ground: string|null}> $rules Per capacity.
	 */
	private function __construct(private readonly array $rules) {
	}//end __construct()

	/**
	 * The policy from a stored map; a capacity missing, or carrying a decision
	 * other than release or withhold, keeps the shipped default, and a withhold
	 * without a ground keeps the default ground.
	 *
	 * @param mixed $stored The stored policy.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
	 */
	public static function fromStored(mixed $stored): self {
		$rules = self::DEFAULT;
		if (is_array($stored) === false) {
			return new self(rules: $rules);
		}

		foreach (self::CAPACITIES as $capacity) {
			$rule = self::storedRule(capacity: $capacity, rule: ($stored[$capacity] ?? null));
			if ($rule !== null) {
				$rules[$capacity] = $rule;
			}
		}

		return new self(rules: $rules);
	}//end fromStored()

	/**
	 * One capacity's stored rule, read back; a withhold without a ground gets the default ground.
	 *
	 * @param string $capacity The capacity.
	 * @param mixed  $rule     The stored rule.
	 *
	 * @return array{decision: string, ground: string|null}|null The rule, or null when it carries no release or withhold.
	 */
	private static function storedRule(string $capacity, mixed $rule): ?array {
		if (self::isKnownDecision(rule: $rule) === false) {
			return null;
		}

		$ground = self::groundOf(capacity: $capacity, rule: $rule);

		$read = ['decision' => $rule['decision'], 'ground' => null];
		if ($ground !== '') {
			$read['ground'] = $ground;
		}

		return $read;
	}//end storedRule()

	/**
	 * The ground of a stored rule; a withhold without one gets the capacity's default ground.
	 *
	 * @param string               $capacity The capacity.
	 * @param array<string, mixed> $rule     The stored rule, with a release or withhold decision.
	 *
	 * @return string The ground, '' for a release without one.
	 */
	private static function groundOf(string $capacity, array $rule): string {
		$ground = trim((string) ($rule['ground'] ?? ''));
		if ($rule['decision'] === 'withhold' && $ground === '') {
			return (string) self::DEFAULT[$capacity]['ground'];
		}

		return $ground;
	}//end groundOf()

	/**
	 * Whether a stored rule carries the decision release or withhold.
	 *
	 * @param mixed $rule The stored rule.
	 *
	 * @return bool
	 */
	private static function isKnownDecision(mixed $rule): bool {
		return is_array($rule) === true && in_array(($rule['decision'] ?? null), ['release', 'withhold'], true) === true;
	}//end isKnownDecision()

	/**
	 * Every capacity's decision and ground, as stored and read back.
	 *
	 * @return array<string, array{decision: string, ground: string|null}>
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md
	 */
	public function rules(): array {
		return $this->rules;
	}//end rules()

	/**
	 * The suggested decision and ground for a capacity; an unknown capacity reads as `unknown`.
	 *
	 * @param string $capacity The capacity.
	 *
	 * @return array{decision: string, ground: string|null}
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-detected-person-gets-a-capacity-suggestion-with-its-source-req-dkp-001
	 */
	public function ruleFor(string $capacity): array {
		return ($this->rules[$capacity] ?? $this->rules[self::UNKNOWN]);
	}//end ruleFor()
}//end class
