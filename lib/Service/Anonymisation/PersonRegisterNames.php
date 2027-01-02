<?php

/**
 * PersonRegisterNames
 *
 * The normalised names one detection run checks PERSON detections against (REQ-DKP-003).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

/**
 * The persons register's names and the place register's names, each a set of normalised names.
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
 */
final readonly class PersonRegisterNames {

	/**
	 * Constructor.
	 *
	 * @param array<string, true> $persons The persons register's normalised names.
	 * @param array<string, true> $places  The place register's normalised names.
	 */
	public function __construct(
		public array $persons=[],
		public array $places=[],
	) {
	}//end __construct()

	/**
	 * Whether the persons register holds a normalised name.
	 *
	 * @param string $name The normalised name.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
	 */
	public function isPerson(string $name): bool {
		return isset($this->persons[$name]) === true;
	}//end isPerson()

	/**
	 * Whether a normalised name is a place name or starts a word of one ("willem de zwijger" in "willem de zwijgerlaan").
	 *
	 * @param string $name The normalised name.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
	 */
	public function inPlaceName(string $name): bool {
		foreach (array_keys($this->places) as $place) {
			if (str_contains(' '.$place, ' '.$name) === true) {
				return true;
			}
		}

		return false;
	}//end inPlaceName()
}//end class
