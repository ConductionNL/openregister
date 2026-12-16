<?php

/**
 * EntityRecognitionPeople
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterMatcher;

/**
 * The registers a detected person is read against: the officials (capacity) and the persons and places.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
 */
final class EntityRecognitionPeople {
	/**
	 * Bundle the person registers.
	 *
	 * @param OfficialsDirectory|null    $officials       The register of officials a person's capacity is read from (REQ-DKP-001).
	 * @param PersonRegisterMatcher|null $personRegisters The persons and place registers a person is matched against (REQ-DKP-003).
	 *
	 * @spec openspec/specs/text-extraction/spec.md#requirement-file-and-object-chunk-extraction-lifecycle
	 */
	public function __construct(
		public readonly ?OfficialsDirectory $officials=null,
		public readonly ?PersonRegisterMatcher $personRegisters=null,
	) {
	}//end __construct()
}//end class
