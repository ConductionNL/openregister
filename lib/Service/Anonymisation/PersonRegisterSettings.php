<?php

/**
 * The persons register a detection run is matched with, and the confidence a match adds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

/**
 * The persons register and its boost, as read from the anonymisation settings for one batch.
 *
 * @spec openspec/specs/person-aware-detection/spec.md#requirement-a-person-detection-is-checked-against-the-organisations-own-registers-before-it-is-proposed-req-dkp-003
 */
final class PersonRegisterSettings {

	/**
	 * Constructor.
	 *
	 * @param array<string, string>|null $personRegister The persons register and purpose (PersonRegisterSource::personRegister()).
	 * @param float                      $boost          The confidence a match adds.
	 */
	public function __construct(
		public readonly ?array $personRegister,
		public readonly float $boost
	) {
	}//end __construct()
}//end class
