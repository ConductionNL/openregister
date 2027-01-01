<?php

/**
 * OpenRegister DraftKeysRequest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * Whether a list request asks for the draft keys of its rows.
 *
 * Moved out of DraftKeysOnList, which is bound to one listing and its
 * collaborators, so the controller can ask the question before it builds one.
 * Holds no state; the request parameters are its only input.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
 */
final class DraftKeysRequest {

	/**
	 * Whether the request parameters ask for draft keys (`_drafts`, read as a boolean).
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
	 */
	public static function asked(array $params): bool {
		return filter_var(($params[DraftKeysOnList::PARAM] ?? false), FILTER_VALIDATE_BOOLEAN) === true;
	}//end asked()
}//end class
