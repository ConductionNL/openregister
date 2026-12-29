<?php

/**
 * ObjectTextReextractor: an object's text is extracted again, with the force flag on.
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

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use Exception;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Kernel\Contracts\ObjectTextReextractorInterface;

/**
 * Forces a fresh extraction of one object through TextExtractionService.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ObjectTextReextractor implements ObjectTextReextractorInterface {

	/**
	 * Constructor.
	 *
	 * @param TextExtractionService $extraction The service that extracts an object's text.
	 */
	public function __construct(
		private readonly TextExtractionService $extraction,
	) {
	}//end __construct()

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
	#[\Override]
	public function reextractObject(int $objectId): void {
		$this->extraction->extractObject(objectId: $objectId, forceReExtract: true);
	}//end reextractObject()
}//end class
