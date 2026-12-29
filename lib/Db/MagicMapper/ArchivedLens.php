<?php

/**
 * ArchivedLens: Reads which archive lens a search query asks for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Reads which archive lens a search query asks for: the working set, the archive only, or both.
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
 */
final class ArchivedLens {

	/**
	 * Resolve the archive lens a query asks for.
	 *
	 * `_archived` absent or false keeps the working set, `_archived=true` (or
	 * any value PHP reads as boolean true) asks for the archive only, and
	 * `_archived=any` (in any case) asks for both. Every other value keeps
	 * the working set, because an unrecognised lens must never silently widen
	 * what a list shows.
	 *
	 * ⚠️ `filter_var(..., FILTER_VALIDATE_BOOLEAN)` alone cannot do this. It
	 * maps the string `"any"` to false, which is indistinguishable from
	 * `_archived=false` — so the one parameter value that means "show me
	 * everything" would have quietly meant "hide the archive".
	 *
	 * @param array $query The search query parameters.
	 *
	 * @return string One of MagicSearchHandler's ARCHIVED_* constants.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public function modeOf(array $query): string {
		$raw = ($query['_archived'] ?? null);

		if (is_string($raw) === true && strtolower(trim($raw)) === MagicSearchHandler::ARCHIVED_ANY) {
			return MagicSearchHandler::ARCHIVED_ANY;
		}

		if (filter_var($raw, FILTER_VALIDATE_BOOLEAN) === true) {
			return MagicSearchHandler::ARCHIVED_ONLY;
		}

		return MagicSearchHandler::ARCHIVED_EXCLUDE;
	}//end modeOf()
}//end class
