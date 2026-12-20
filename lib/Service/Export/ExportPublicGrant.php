<?php

/**
 * ExportPublicGrant
 *
 * Whether an authorization verb's grant list names the `public` principal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Export
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

/**
 * Reads a grant list for the `public` principal, as a name or a rule entry.
 *
 * Built by {@see ExportRightService::refusalForAnonymous()}: an anonymous
 * export is allowed only when the export (or read) verb names `public`.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportPublicGrant {

	/**
	 * Whether a grant list names the `public` principal, as a name or a rule entry.
	 *
	 * @param mixed $grant The list of an authorization verb.
	 *
	 * @return bool True when `public` is in it.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function namesPublic(mixed $grant): bool {
		if (is_array($grant) === false) {
			return false;
		}

		foreach ($grant as $entry) {
			if ($this->isPublicEntry(entry: $entry) === true) {
				return true;
			}
		}

		return false;
	}//end namesPublic()

	/**
	 * Whether one grant entry is the `public` principal, as a name or a rule entry.
	 *
	 * @param mixed $entry The grant entry.
	 *
	 * @return bool True when it names `public`.
	 */
	private function isPublicEntry(mixed $entry): bool {
		if ($entry === ExportRightService::PUBLIC_PRINCIPAL) {
			return true;
		}

		return is_array($entry) === true && ($entry['group'] ?? null) === ExportRightService::PUBLIC_PRINCIPAL;
	}//end isPublicEntry()

}//end class
