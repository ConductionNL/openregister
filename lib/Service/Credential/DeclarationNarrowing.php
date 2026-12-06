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
		$baseId = ($entry['extends'] ?? null);
		$base = null;
		if (is_string($baseId) === true) {
			$base = ($catalogue[$baseId] ?? null);
		}

		if (is_array($base) === false) {
			return 'extends names no reviewed provider';
		}

		if (($base['inject_only'] ?? false) === true || isset($base['kind']) === true) {
			return 'extends names a provider that cannot be narrowed';
		}

		if (($entry['baseUrl'] ?? null) !== ($base['baseUrl'] ?? null)
			|| ($entry['authScheme'] ?? null) !== ($base['authScheme'] ?? null)
		) {
			return 'extends must keep the base baseUrl and authScheme';
		}

		foreach ($entry['allowRules'] as $rule) {
			if ($this->ruleIsCovered(rule: $rule, baseRules: ($base['allowRules'] ?? [])) === false) {
				return 'the rule ' . $rule['method'] . ' ' . $rule['pathPattern'] . ' is not narrower than the base';
			}
		}

		return null;
	}//end narrowingError()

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
			if (is_array($baseRule) === true
				&& strtoupper((string)($baseRule['method'] ?? '')) === $rule['method']
				&& $this->covers(basePattern: (string)($baseRule['pathPattern'] ?? ''), declaredPattern: $rule['pathPattern']) === true
			) {
				return true;
			}
		}

		return false;
	}//end ruleIsCovered()

	/**
	 * Whether the base pattern's `*`s can absorb the declared pattern, literal for literal.
	 *
	 * @param string $base     The base pattern (literals and `*` only).
	 * @param string $declared The declared pattern (literals and `*` only).
	 *
	 * @return bool True when every declared token is consumed.
	 */
	private function absorbs(string $base, string $declared): bool {
		$baseLength = strlen($base);
		$declaredLength = strlen($declared);

		// $reach[$j] — the base prefix of length $i can consume the declared prefix of length $j.
		$reach = array_fill(0, ($declaredLength + 1), false);
		$reach[0] = true;
		for ($i = 1; $i <= $baseLength; $i++) {
			$next = array_fill(0, ($declaredLength + 1), false);
			$baseChar = $base[($i - 1)];
			for ($j = 0; $j <= $declaredLength; $j++) {
				if ($baseChar === '*') {
					// A base `*` consumes nothing, or extends over the next declared token.
					$next[$j] = ($reach[$j] === true || ($j > 0 && $next[($j - 1)] === true));
					continue;
				}

				// A base literal only matches the same declared literal, never a declared `*`.
				$next[$j] = ($j > 0 && $reach[($j - 1)] === true && $declared[($j - 1)] === $baseChar);
			}

			$reach = $next;
		}

		return $reach[$declaredLength];
	}//end absorbs()

	/**
	 * Whether a declared pattern is simple enough to reason about.
	 *
	 * @param string $pattern The declared pattern.
	 *
	 * @return bool True for a `/`-rooted pattern of literals and `*` with no traversal.
	 */
	private function isProvablePattern(string $pattern): bool {
		if ($pattern === '' || $pattern[0] !== '/' || strpbrk($pattern, '?[\\') !== false) {
			return false;
		}

		$segments = explode('/', substr($pattern, 1));
		foreach ($segments as $index => $segment) {
			if ($segment === '..' || $segment === '.' || ($segment === '' && $index < (count($segments) - 1))) {
				return false;
			}
		}

		return str_contains($pattern, '..') === false;
	}//end isProvablePattern()
}//end class
