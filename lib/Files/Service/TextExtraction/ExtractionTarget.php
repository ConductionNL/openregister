<?php

/**
 * ExtractionTarget: an object found for text extraction, with the id its text is indexed under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * An object found for text extraction, with the numeric id its text is indexed under.
 *
 * The object is read once and handed on, so the stamp and the text are that
 * object's own (openregister#17397). Asked for by numeric id, it keeps that
 * id; asked for by uuid, it takes the object's own id.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
final class ExtractionTarget {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object    The object found.
	 * @param int|string   $requested The numeric id or the uuid it was asked for by.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		private readonly int|string $requested,
	) {
	}//end __construct()

	/**
	 * The numeric id the object's text is indexed under.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
	 */
	public function objectId(): int {
		if (is_int($this->requested) === true) {
			return $this->requested;
		}

		return (int)$this->object->getId();
	}//end objectId()
}//end class
