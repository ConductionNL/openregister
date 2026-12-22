<?php

/**
 * OpenRegister audit replies trait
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

use OCP\AppFramework\Http\JSONResponse;

/**
 * The answers the audit-trail routes share, used as `self::`.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
trait AuditRepliesTrait {

	/**
	 * The 409 an identifier two objects of the register and schema hold answers.
	 *
	 * Same body as the object routes (#4037): neither object's history is returned,
	 * and no uuid is named.
	 *
	 * @param string $id The identifier from the path.
	 *
	 * @return JSONResponse HTTP 409 `ambiguous-identifier`.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private static function ambiguousIdentifier(string $id): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => sprintf('Identifier "%s" matches more than one object in this register and schema', $id),
				'error' => 'ambiguous-identifier',
			],
			statusCode: 409
		);
	}//end ambiguousIdentifier()
}//end trait
