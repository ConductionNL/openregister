<?php

/**
 * A stand-in object that only names a register, for reading that register's survey records.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Builds the unsaved object the survey readers take as "within this register".
 *
 * No state, no collaborators: it only makes a new entity and names its register.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
 */
final class SurveyRegisterProbe {

	/**
	 * A stand-in object placed in a register, for reading the survey records of that register.
	 *
	 * @param string $register The register id, uuid or slug.
	 *
	 * @return ObjectEntity An unsaved object that only names the register.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
	 */
	public static function in(string $register): ObjectEntity {
		$probe = new ObjectEntity();
		$probe->setRegister($register);

		return $probe;
	}//end in()
}//end class
