<?php

/**
 * DeclarationNarrowing — decides whether an `extends` declaration is provably narrower than its base.
 *
 * A declared rule is narrower than a base rule only when the method is identical
 * and the base pattern can be shown to match every path the declared pattern can
 * produce, treating each `*` in the declared pattern as "could be anything".
 * Anything that cannot be shown is rejected, never escalated to an approval request.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-that-widens-beyond-its-base-is-rejected-never-escalated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The narrowing test of an `extends` declaration against the reviewed catalogue.
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-that-widens-beyond-its-base-is-rejected-never-escalated
 */
final class DeclarationNarrowing {

	/**
	 * The problem with an `extends` declaration, or null when it is provably narrower.
	 *
	 * @param array<string, mixed> $entry     The entry, already shape-checked.
	 * @param array<string, mixed> $catalogue The reviewed catalogue.
	 *
	 * @return string|null The problem.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-that-widens-beyond-its-base-is-rejected-never-escalated
	 */
	public function narrowingError(array $entry, array $catalogue): ?string {
		$base = self::baseOf(entry: $entry, catalogue: $catalogue);
		if ($base === null) {
			return 'extends names no reviewed provider';
		}

		return (self::baseShapeError(entry: $entry, base: $base) ?? $this->uncoveredRuleError(entry: $entry, base: $base));
	}//end narrowingError()

	/**
	 * The reviewed entry an `extends` declaration names, or null when it names none.
	 *
	 * @param array<string, mixed> $entry     The declared entry.
	 * @param array<string, mixed> $catalogue The reviewed catalogue.
	 *
	 * @return array<string, mixed>|null The base entry.
	 */
	private static function baseOf(array $entry, array $catalogue): ?array {
		$baseId = ($entry['extends'] ?? null);
		if (is_string($baseId) === false || is_array($catalogue[$baseId] ?? null) === false) {
			return null;
		}

		return $catalogue[$baseId];
	}//end baseOf()

	/**
	 * Why a base cannot be narrowed by this entry, or null when it can.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param array<string, mixed> $base  The reviewed base entry.
	 *
	 * @return string|null The problem.
	 */
	private static function baseShapeError(array $entry, array $base): ?string {
		if (($base['inject_only'] ?? false) === true || isset($base['kind']) === true) {
			return 'extends names a provider that cannot be narrowed';
		}

		if (self::keepsEndpoint(entry: $entry, base: $base) === false) {
			return 'extends must keep the base baseUrl and authScheme';
		}

		return null;
	}//end baseShapeError()

	/**
	 * Whether the entry keeps the base's baseUrl and authScheme.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param array<string, mixed> $base  The reviewed base entry.
	 *
	 * @return bool True when both are unchanged.
	 */
	private static function keepsEndpoint(array $entry, array $base): bool {
		$endpoint = static fn (array $from): array => [($from['baseUrl'] ?? null), ($from['authScheme'] ?? null)];

		return $endpoint($entry) === $endpoint($base);
	}//end keepsEndpoint()

	/**
	 * The first declared rule no base rule covers, as a problem, or null when every rule is covered.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param array<string, mixed> $base  The reviewed base entry.
	 *
	 * @return string|null The problem.
	 */
	private function uncoveredRuleError(array $entry, array $base): ?string {
		foreach ($entry['allowRules'] as $rule) {
			if ($this->ruleIsCovered(rule: $rule, baseRules: ($base['allowRules'] ?? [])) === false) {
				return 'the rule ' . $rule['method'] . ' ' . $rule['pathPattern'] . ' is not narrower than the base';
			}
		}

		return null;
	}//end uncoveredRuleError()

	/**
	 * Whether a base `fnmatch()` pattern matches every path a declared pattern can produce.
	 *
	 * Each `*` in the declared pattern may stand for anything, so only a `*` in the base
	 * pattern can absorb it. A declared pattern holding any other glob syntax (`?`, `[`,
	 * `\`), a `..` or an empty segment, or not rooted at `/`, is never provably narrower.
	 * A base pattern holding such syntax only covers an identical declared pattern.
	 *
	 * @param string $basePattern     The reviewed rule's pattern.
	 * @param string $declaredPattern The declared rule's pattern.
	 *
	 * @return bool True only when the inclusion is shown.
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declaration-that-widens-beyond-its-base-is-rejected-never-escalated
	 */
	public function covers(string $basePattern, string $declaredPattern): bool {
		if ($this->isProvablePattern(pattern: $declaredPattern) === false || $basePattern === '') {
			return false;
		}

		if ($basePattern === $declaredPattern) {
			return true;
		}

		if (strpbrk($basePattern, '?[\\') !== false) {
			return false;
		}

		return $this->absorbs(base: $basePattern, declared: $declaredPattern);
	}//end covers()

	/**
	 * Whether one declared rule is covered by a base rule with the same method.
	 *
	 * @param array<string, mixed> $rule      The declared rule.
	 * @param mixed                $baseRules The base entry's allow-rules.
	 *
	 * @return bool True when a base rule covers it.
	 */
	private function ruleIsCovered(array $rule, mixed $baseRules): bool {
		if (is_array($baseRules) === false) {
			return false;
		}

		foreach ($baseRules as $baseRule) {
			if ($this->baseRuleCovers(baseRule: $baseRule, rule: $rule) === true) {
				return true;
			}
		}

		return false;
	}//end ruleIsCovered()

	/**
	 * Whether one base rule has the declared rule's method and covers its pattern.
	 *
	 * @param mixed                $baseRule The base rule.
	 * @param array<string, mixed> $rule     The declared rule.
	 *
	 * @return bool True when it covers the rule.
	 */
	private function baseRuleCovers(mixed $baseRule, array $rule): bool {
		if (is_array($baseRule) === false || strtoupper((string)($baseRule['method'] ?? '')) !== $rule['method']) {
			return false;
		}

		return $this->covers(basePattern: (string)($baseRule['pathPattern'] ?? ''), declaredPattern: $rule['pathPattern']);
	}//end baseRuleCovers()

	/**
	 * Whether the base pattern's `*`s can absorb the declared pattern, literal for literal.
	 *
	 * @param string $base     The base pattern (literals and `*` only).
	 * @param string $declared The declared pattern (literals and `*` only).
	 *
	 * @return bool True when every declared token is consumed.
	 */
	private function absorbs(string $base, string $declared): bool {
		$baseLength     = strlen($base);
		$declaredLength = strlen($declared);

		// $reach[$j] — the base prefix of length $i can consume the declared prefix of length $j.
		$reach = array_fill(0, ($declaredLength + 1), false);
		$reach[0] = true;
		for ($i = 0; $i < $baseLength; $i++) {
			if ($base[$i] === '*') {
				$reach = self::starStep(reach: $reach);
				continue;
			}

			$reach = self::literalStep(reach: $reach, matches: self::matchesOf(declared: $declared, literal: $base[$i]));
		}

		return $reach[$declaredLength];
	}//end absorbs()

	/**
	 * One base `*`: it consumes nothing, or extends over the next declared token.
	 *
	 * @param array<int, bool> $reach Which declared prefixes the base prefix so far consumes.
	 *
	 * @return array<int, bool> The same after the `*`.
	 */
	private static function starStep(array $reach): array {
		$next = [];
		foreach ($reach as $j => $reached) {
			$next[$j] = ($reached === true || ($j > 0 && $next[($j - 1)] === true));
		}

		return $next;
	}//end starStep()

	/**
	 * One base literal: it only matches the same declared literal, never a declared `*`.
	 *
	 * @param array<int, bool> $reach   Which declared prefixes the base prefix so far consumes.
	 * @param array<int, bool> $matches Per declared token, whether it is the base literal.
	 *
	 * @return array<int, bool> The same after the literal.
	 */
	private static function literalStep(array $reach, array $matches): array {
		$next   = [0 => false];
		$length = count($reach);
		for ($j = 1; $j < $length; $j++) {
			$next[$j] = ($reach[($j - 1)] === true && $matches[($j - 1)] === true);
		}

		return $next;
	}//end literalStep()

	/**
	 * Per token of the declared pattern, whether it is the given base literal.
	 *
	 * @param string $declared The declared pattern.
	 * @param string $literal  The base literal.
	 *
	 * @return array<int, bool> One flag per declared token, in order.
	 */
	private static function matchesOf(string $declared, string $literal): array {
		$matches = [];
		for ($j = 0; $j < strlen($declared); $j++) {
			$matches[$j] = ($declared[$j] === $literal);
		}

		return $matches;
	}//end matchesOf()

	/**
	 * Whether a declared pattern is simple enough to reason about.
	 *
	 * @param string $pattern The declared pattern.
	 *
	 * @return bool True for a `/`-rooted pattern of literals and `*` with no traversal.
	 */
	private function isProvablePattern(string $pattern): bool {
		if (str_starts_with($pattern, '/') === false || strpbrk($pattern, '?[\\') !== false) {
			return false;
		}

		$segments = explode('/', substr($pattern, 1));
		$last     = (count($segments) - 1);
		foreach ($segments as $index => $segment) {
			if (self::isUnprovableSegment(segment: $segment, isLast: $index === $last) === true) {
				return false;
			}
		}

		return str_contains($pattern, '..') === false;
	}//end isProvablePattern()

	/**
	 * Whether one path segment of a declared pattern defeats the proof: a traversal, or an empty inner segment.
	 *
	 * @param string $segment The segment.
	 * @param bool   $isLast  Whether it is the last segment, which may be empty (a trailing `/`).
	 *
	 * @return bool True when the segment cannot be reasoned about.
	 */
	private static function isUnprovableSegment(string $segment, bool $isLast): bool {
		return in_array($segment, ['..', '.'], true) === true || ($segment === '' && $isLast === false);
	}//end isUnprovableSegment()
}//end class
