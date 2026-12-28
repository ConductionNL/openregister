<?php

/**
 * The reason a person gave for a write, for the audit entry it produces.
 *
 * An update body may carry `_reason`: free text saying why the change was
 * made. It is not part of the object, so the controller keeps it off the
 * stored data and holds it here while the save runs; the audit trail reads it
 * and records it as `changed._reason` on the entry of that write.
 *
 * Request-scoped and stacked, like WriteCause: a reason applies only to the
 * write it was given with, and `finally` takes it off again, so a later write
 * in the same request never inherits it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Holds the reason of the write in progress.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
 */
final class ChangeReason {

	/**
	 * The longest reason kept; a longer one is cut to this many characters.
	 */
	public const MAX_LENGTH = 1000;

	/**
	 * The reasons of the writes in progress, innermost last.
	 *
	 * @var list<string|null>
	 */
	private static array $reasons = [];

	/**
	 * Run a write with the reason its request gave.
	 *
	 * @param mixed    $reason    The request's `_reason` value; anything but a non-blank string means no reason.
	 * @param callable $operation The write.
	 *
	 * @return mixed What the write returned.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
	 */
	public function during(mixed $reason, callable $operation): mixed {
		self::$reasons[] = self::normalise(reason: $reason);

		try {
			return $operation();
		} finally {
			array_pop(self::$reasons);
		}
	}//end during()

	/**
	 * The reason of the innermost write in progress.
	 *
	 * @return string|null The reason, or null when none was given.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
	 */
	public function current(): ?string {
		if (self::$reasons === []) {
			return null;
		}

		return self::$reasons[array_key_last(self::$reasons)];
	}//end current()

	/**
	 * A request value as a stored reason.
	 *
	 * @param mixed $reason The request's `_reason` value.
	 *
	 * @return string|null The trimmed, length-capped reason, or null.
	 */
	private static function normalise(mixed $reason): ?string {
		if (is_string($reason) === false || trim($reason) === '') {
			return null;
		}

		return mb_substr(trim($reason), 0, self::MAX_LENGTH);
	}//end normalise()
}//end class
