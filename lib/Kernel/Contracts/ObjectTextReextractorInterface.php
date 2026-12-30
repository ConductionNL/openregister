<?php

/**
 * ObjectTextReextractorInterface: extract one object's text again, even when it has not changed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Kernel\Contracts;

use Exception;

/**
 * Forces a fresh text extraction of one object, so callers need no force flag on the extraction contract.
 */
interface ObjectTextReextractorInterface {

	/**
	 * Extract an object's text again, even when the object has not changed since its last extraction.
	 *
	 * @param int $objectId Object ID
	 *
	 * @return void
	 *
	 * @throws Exception If extraction fails
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function reextractObject(int $objectId): void;
}//end interface
