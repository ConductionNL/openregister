<?php

/**
 * A filter over the rows of a related schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

/**
 * How a related-row filter follows its reference: inverse or forward, through a list of uuids or one, and in which register.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class RelatedRowLink {

	/**
	 * Bundle the link.
	 *
	 * @param string      $direction   RelatedRowFilter::DIRECTION_INVERSE or DIRECTION_FORWARD.
	 * @param bool        $throughList Forward only: the object's property holds a list of uuids.
	 * @param string|null $register    Forward only: the register the related schema is read in, when it is not the queried one.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: the flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public string $direction = RelatedRowFilter::DIRECTION_INVERSE,
		public bool $throughList = false,
		public ?string $register = null,
	) {
	}//end __construct()
}//end class
