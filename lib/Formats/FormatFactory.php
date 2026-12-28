<?php

/**
 * FormatFactory: builds the format objects callers outside Formats use.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Formats
 * @package  OCA\OpenRegister\Formats
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Formats;

use Closure;
use OCP\IUserManager;

/**
 * Builds the custom JSON-schema string formats and the extended field type
 * validator, so callers outside the Formats component do not name the
 * concrete format classes. Each method constructs exactly what its caller
 * constructed before.
 *
 * @spec openspec/specs/extended-field-types/spec.md#requirement-the-schema-editor-and-the-openapi-document-know-both-types
 */
final class FormatFactory {

	/**
	 * The custom string formats ValidateObject registers on its opis validator.
	 *
	 * `date-time` accepts ISO 8601 input (optional seconds/timezone), overriding the
	 * opis built-in format whose regex mandates seconds. `email` overrides the
	 * built-in too, with the check the form clients make (see EmailFormat).
	 *
	 * @param IUserManager $userManager Resolves the `user` format's uids.
	 * @param Closure      $planned     Whether a uid is planned in the same save (fn (string $uid): bool).
	 *
	 * @return array<string, object> The resolvers by format.
	 */
	public static function customStringFormats(IUserManager $userManager, Closure $planned): array {
		// The Dutch and web formats are built by their own groups; the order of the keys is unchanged.
		$dutch = DutchStringFormats::all();
		$web   = WebStringFormats::all();

		return [
			'bsn'              => $dutch['bsn'],
			'license-plate-nl' => $dutch['license-plate-nl'],
			'iban'             => $dutch['iban'],
			...self::generalStringFormats(userManager: $userManager, planned: $planned),
			'website'          => $web['website'],
			'nl-phone'         => $dutch['nl-phone'],
			'email'            => $web['email'],
		];
	}//end customStringFormats()

	/**
	 * The string formats that are neither Dutch nor web formats, in their registration order.
	 *
	 * @param IUserManager $userManager Resolves the `user` format's uids.
	 * @param Closure      $planned     Whether a uid is planned in the same save (fn (string $uid): bool).
	 *
	 * @return array<string, object> The resolvers by format.
	 */
	private static function generalStringFormats(IUserManager $userManager, Closure $planned): array {
		return [
			'semver'    => new SemVerFormat(),
			'cron'      => new CronFormat(),
			'time-zone' => new TimeZoneFormat(),
			'user'      => new UserFormat(userManager: $userManager, planned: $planned),
			'date-time' => new Iso8601DateTimeFormat(),
		];
	}//end generalStringFormats()

	/**
	 * A new extended field type validator.
	 *
	 * @return ExtendedFieldTypeValidatorInterface The validator.
	 *
	 * @spec openspec/specs/extended-field-types/spec.md#requirement-the-schema-editor-and-the-openapi-document-know-both-types
	 */
	public static function extendedFieldTypes(): ExtendedFieldTypeValidatorInterface {
		return new ExtendedFieldTypeValidator();
	}//end extendedFieldTypes()

	/**
	 * Whether a value is a semantic version, by the same check the `semver` string format makes.
	 *
	 * An instance method, so a caller outside the Formats component asks the
	 * factory rather than naming the format class or reaching it statically.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean True for a semantic version.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function isSemanticVersion(mixed $value): bool {
		return (new SemVerFormat())->validate(data: $value);
	}//end isSemanticVersion()
}//end class
