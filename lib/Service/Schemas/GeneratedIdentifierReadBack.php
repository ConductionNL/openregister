<?php

/**
 * GeneratedIdentifierReadBack: reads a rendered generated identifier back apart.
 *
 * The expression it reads with is derived from the SAME format string that
 * renders, walked placeholder by placeholder, so the two cannot drift: a
 * placeholder added to rendering is added here in the same edit or neither
 * works. Split out of GeneratedIdentifierDeclaration, which keeps rendering
 * and validation; both use {@see self::PLACEHOLDER}.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * The read-back side of a generated identifier format.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
 */
final class GeneratedIdentifierReadBack {

	/**
	 * A placeholder the format renders: `{seq}`, `{seq:n}`, `{year}` or `{month}`.
	 *
	 * One expression for rendering and for reading back, so the two cannot drift.
	 *
	 * @var string
	 */
	public const PLACEHOLDER = '/\{(seq(?::(\d+))?|year|month)\}/';

	/**
	 * What each kind of placeholder captured in a value, or null when the value does not fit the format.
	 *
	 * A later group of one kind wins. The keys are the kinds `seq`, `year` and
	 * `month`; a format without a kind has no key for it.
	 *
	 * @param string $format The format, with its placeholders.
	 * @param string $value  The rendered value.
	 *
	 * @return array<string, string>|null The captured text per kind, or null when the value does not match.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	public static function capture(string $format, string $value): ?array {
		['pattern' => $pattern, 'groups' => $groups] = self::readBackPattern(format: $format);
		if (preg_match('/^'.$pattern.'$/', $value, $found) !== 1) {
			return null;
		}

		$captured = [];
		foreach ($groups as $index => $kind) {
			$captured[$kind] = ($found[($index + 1)] ?? '');
		}

		return $captured;
	}//end capture()

	/**
	 * Build the expression that reads a rendered value back apart.
	 *
	 * The group NAMES come back beside the pattern, because a capture group's
	 * position means nothing on its own. `Z-{year}-{seq:5}` and `{seq:5}-{year}`
	 * both capture two numbers, and only the name says which is which.
	 *
	 * @param string $format The format, with its placeholders.
	 *
	 * @return array{pattern: string, groups: array<int, string>} The pattern and the kind of each group.
	 */
	private static function readBackPattern(string $format): array {
		[$pattern, $groups, $offset] = ['', [], 0];
		preg_match_all(self::PLACEHOLDER, $format, $matches, PREG_OFFSET_CAPTURE);
		foreach ($matches[0] as $index => $placeholder) {
			$name = $matches[1][$index][0];
			$pattern .= preg_quote(substr($format, $offset, ($placeholder[1] - $offset)), '/');
			$pattern .= self::groupFor(name: $name, declaredPad: $matches[2][$index][0]);
			$offset = ($placeholder[1] + strlen($placeholder[0]));
			$groups[] = self::kindOf(name: $name);
		}

		$pattern .= preg_quote(substr($format, $offset), '/');
		return ['pattern' => $pattern, 'groups' => $groups];
	}//end readBackPattern()

	/**
	 * The kind of a placeholder, with a padded sequence normalised to `seq`.
	 *
	 * `{seq:5}` captures as `seq:5`, so the KIND has to be normalised before it
	 * is recorded. Storing the raw capture instead leaves every padded sequence
	 * unrecognised further down, and parsing then answers null for a value
	 * this very format rendered.
	 *
	 * @param string $name The placeholder as captured.
	 *
	 * @return string The kind: seq, year or month.
	 */
	private static function kindOf(string $name): string {
		if (str_starts_with($name, 'seq') === true) {
			return 'seq';
		}

		return $name;
	}//end kindOf()

	/**
	 * The capture group one placeholder reads back as.
	 *
	 * A padded sequence can also have GROWN past its padding, so the lower bound
	 * is the pad and there is no upper bound. Anchoring it at exactly the pad
	 * would make the hundred-thousand-and-first value of a five-digit format
	 * unparseable, and an import of it would then advance no counter at all.
	 *
	 * @param string $name        The placeholder as captured.
	 * @param string $declaredPad The declared pad of a sequence, empty when none.
	 *
	 * @return string The capture group.
	 */
	private static function groupFor(string $name, string $declaredPad): string {
		return match ($name) {
			'year' => '(\d{4})',
			'month' => '(\d{2})',
			default => '(\d{'.self::padOf(declaredPad: $declaredPad).',})',
		};
	}//end groupFor()

	/**
	 * The least number of digits a sequence reads back as: its declared pad, else one.
	 *
	 * @param string $declaredPad The declared pad, empty when none.
	 *
	 * @return int The least number of digits.
	 */
	private static function padOf(string $declaredPad): int {
		if ($declaredPad === '') {
			return 1;
		}

		return (int)$declaredPad;
	}//end padOf()
}//end class
