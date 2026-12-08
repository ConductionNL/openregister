<?php

/**
 * SchemaSlugRenamePlan: reads a `renameSchema` migration plan.
 *
 * Whether a plan asks for a slug rename, and what is wrong with one; split
 * from SchemaSlugRename so a plan is checked without the rename service.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

/**
 * Reads a slug rename plan: whether a plan asks for one, and what is wrong with it.
 *
 * Stateless, so the migration service checks a plan without reaching into
 * the rename service, which holds the run and schema mappers.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
final class SchemaSlugRenamePlan {

	/**
	 * Whether a plan asks for a slug rename.
	 *
	 * @param array<int|string, mixed> $plan The transform chain.
	 *
	 * @return bool True when any step is a `renameSchema`.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public static function isSlugRename(array $plan): bool {
		foreach ($plan as $step) {
			if (is_array($step) === true && ($step['op'] ?? null) === SchemaSlugRename::OP) {
				return true;
			}
		}

		return false;
	}//end isSlugRename()

	/**
	 * The problems with a slug rename plan; empty when it is valid.
	 *
	 * A slug rename runs alone: it changes the schema, not its objects, so it
	 * does not combine with the per-object transforms.
	 *
	 * @param array<int|string, mixed> $plan The transform chain.
	 *
	 * @return array<int, string> The problems.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public static function problems(array $plan): array {
		if (count($plan) !== 1) {
			return ['A renameSchema transform must be the only transform in its plan.'];
		}

		$step = array_values($plan)[0];
		$from = self::slugOf(value: ($step['from'] ?? null));
		$to   = self::slugOf(value: ($step['to'] ?? null));
		if ($from === '' || $to === '') {
			return ['renameSchema transform #0 requires "from" and "to".'];
		}

		if ($from === $to) {
			return ['renameSchema transform #0 renames a slug to itself.'];
		}

		return [];
	}//end problems()

	/**
	 * A slug from a plan value; '' when it is not a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The slug.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public static function slugOf(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end slugOf()
}//end class
