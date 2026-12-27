<?php

/**
 * Where the mapping language differs from plain Twig, on purpose.
 *
 * Each entry closes a trap a mapping author fell into (finding 23 of
 * integrations-as-flow-configuration):
 * - `is defined` and `??` accept any expression on the left ({@see MappingDefinedTest}, {@see MappingNullCoalesce});
 * - `merge` keeps the keys of a map, so numeric ids stay ids ({@see merge()});
 * - `is string` and `is number` exist;
 * - an input field `_key` survives a loop ({@see MappingLoopKeyVisitor});
 * - `fail(reason)` rejects the item with a reason ({@see MappingRejected}).
 * The kept backslashes of `matches` patterns are the lexer's ({@see MappingLexer}).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Twig
 * @package  OCA\OpenRegister\Twig
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Twig;

use Traversable;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * The mapping language's own tests, filter, function, operator and visitor.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
final class MappingLanguageExtension extends AbstractExtension {

	/**
	 * `merge` that keeps map keys.
	 *
	 * @return TwigFilter[] The filters.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getFilters(): array {
		return [new TwigFilter('merge', [self::class, 'merge'])];
	}//end getFilters()

	/**
	 * `fail(reason)`.
	 *
	 * @return TwigFunction[] The functions.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getFunctions(): array {
		return [new TwigFunction('fail', [self::class, 'fail'])];
	}//end getFunctions()

	/**
	 * `defined` for any expression, `string` and `number`.
	 *
	 * @return TwigTest[] The tests.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getTests(): array {
		return [
			new TwigTest('defined', null, ['node_class' => MappingDefinedTest::class, 'always_allowed_in_sandbox' => true]),
			new TwigTest('string', static fn (mixed $value): bool => is_string($value)),
			new TwigTest('number', static fn (mixed $value): bool => is_int($value) === true || is_float($value) === true),
		];
	}//end getTests()

	/**
	 * `??` for any expression.
	 *
	 * @return array<int, MappingNullCoalesce> The expression parsers.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getExpressionParsers(): array {
		return [new MappingNullCoalesce()];
	}//end getExpressionParsers()

	/**
	 * The loop key that leaves an input `_key` alone.
	 *
	 * @return array<int, MappingLoopKeyVisitor> The node visitors.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function getNodeVisitors(): array {
		return [new MappingLoopKeyVisitor()];
	}//end getNodeVisitors()

	/**
	 * Two lists appended; anything with keys combined key by key, the right side winning.
	 *
	 * Twig's `merge` is `array_merge`, which renumbers integer keys, so a map
	 * keyed by numeric ids (`{"10": a}|merge({"20": b})`) came out as `[a, b]`.
	 *
	 * @param mixed $left  The left side.
	 * @param mixed $right The right side.
	 *
	 * @return array The merged value.
	 *
	 * @throws RuntimeError When a side is neither a list nor a map.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	public static function merge(mixed $left, mixed $right): array {
		$left  = self::asArray(value: $left);
		$right = self::asArray(value: $right);
		if (array_is_list($left) === true && array_is_list($right) === true) {
			return array_merge($left, $right);
		}

		return array_replace($left, $right);
	}//end merge()

	/**
	 * Reject the item being mapped.
	 *
	 * @param mixed $reason Why.
	 *
	 * @return never
	 *
	 * @throws MappingRejected Always.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	public static function fail(mixed $reason = ''): never {
		$text = '';
		if (is_scalar($reason) === true) {
			$text = trim((string)$reason);
		}

		if ($text === '') {
			$text = 'rejected by the mapping';
		}

		throw new MappingRejected(reason: $text);
	}//end fail()

	/**
	 * A side of `merge` as an array.
	 *
	 * @param mixed $value The side.
	 *
	 * @return array The array.
	 *
	 * @throws RuntimeError When the side is neither a list nor a map.
	 */
	private static function asArray(mixed $value): array {
		if ($value === null) {
			return [];
		}

		if ($value instanceof Traversable) {
			return iterator_to_array($value);
		}

		if (is_array($value) === false) {
			throw new RuntimeError(sprintf('The "merge" filter only works with sequences and mappings, got "%s".', get_debug_type($value)));
		}

		return $value;
	}//end asArray()
}//end class
