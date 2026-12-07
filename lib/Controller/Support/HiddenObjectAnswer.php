<?php

/**
 * The one answer for an object the caller cannot read: a 404, never a 403.
 *
 * Split out of ObjectSharingEndpoint, which holds the object service and logger; the answer needs neither,
 * so the sharing controllers reach it statically, as with the other stateless helpers listed in phpmd.xml.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Builds the 404 for an object the caller cannot read.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class HiddenObjectAnswer {

	/**
	 * The one answer for an object the caller cannot read.
	 *
	 * @return JSONResponse A 404.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public static function notFound(): JSONResponse {
		return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
	}//end notFound()
}//end class
