<?php

/**
 * GeneratedIdentifierFormatRules: refuses a generated identifier format that cannot produce a unique value.
 *
 * Split out of GeneratedIdentifierDeclaration, which calls it once it has read
 * the format and the reset period.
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
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * The checks a generated identifier format must pass.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */
final class GeneratedIdentifierFormatRules {

	/**
	 * Refuse a format that cannot produce a unique value.
	 *
	 * Three refusals, each for a value that would look right and collide:
	 * - An unknown placeholder renders as itself, so every object gets the
	 *   same literal text where its number should be.
	 * - A format with no `{seq}` has nothing that varies, so every object gets
	 *   the same identifier.
	 * - `resetOn: year` without `{year}` restarts the counter each January
	 *   while rendering the same strings as last year, which is the worst of
	 *   the three: it works for a year.
	 *
	 * @param string $format  The format, with its placeholders.
	 * @param string $resetOn When the counter restarts.
	 * @param string $path    The property's path, for the error message.
	 *
	 * @throws GeneratedIdentifierException When the format is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public static function assertRenderable(string $format, string $resetOn, string $path): void {
		self::assertKnownPlaceholders(format: $format, path: $path);
		if (preg_match('/\{seq(?::\d+)?\}/', $format) !== 1) {
			$message = '%s.format at \'%s\' has no {seq} placeholder, so every object would get the same identifier.';
			throw self::refusal(message: $message, path: $path);
		}

		if ($resetOn === GeneratedIdentifierDeclaration::RESET_YEAR && str_contains($format, '{year}') === false) {
			$message = '%s.format at \'%s\' resets each year but does not render {year}, so next year repeats this year\'s identifiers.';
			throw self::refusal(message: $message, path: $path);
		}
	}//end assertRenderable()

	/**
	 * Refuse a placeholder the format cannot render.
	 *
	 * @param string $format The format, with its placeholders.
	 * @param string $path   The property's path, for the error message.
	 *
	 * @throws GeneratedIdentifierException When a placeholder is unknown.
	 *
	 * @return void
	 */
	private static function assertKnownPlaceholders(string $format, string $path): void {
		preg_match_all('/\{([^}]*)\}/', $format, $matches);
		foreach ($matches[1] as $placeholder) {
			if (preg_match('/^(seq(?::\d+)?|year|month)$/D', $placeholder) !== 1) {
				$message = '%s.format at \'%s\' uses unknown placeholder \'{%s}\'. It accepts {seq}, {seq:n}, {year} and {month}.';
				throw new GeneratedIdentifierException(
					sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $path, $placeholder),
					path: $path
				);
			}
		}
	}//end assertKnownPlaceholders()

	/**
	 * A refusal whose message names the annotation and the property's path, in that order.
	 *
	 * @param string $message The message, with `%s` for the annotation and the path.
	 * @param string $path    The property's path.
	 *
	 * @return GeneratedIdentifierException The refusal.
	 */
	private static function refusal(string $message, string $path): GeneratedIdentifierException {
		return new GeneratedIdentifierException(sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $path), path: $path);
	}//end refusal()
}//end class
