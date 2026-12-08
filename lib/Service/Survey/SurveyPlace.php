<?php

/**
 * A stand-in object placed in a register, for reading that register's survey records.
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
 * Where survey records are read: an unsaved object that only names the register.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * results and invitation services (listed in phpmd.xml StaticAccess). Split out
 * of SurveyRecords, whose placeIn() delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class SurveyPlace {

	/**
	 * A stand-in object placed in a register.
	 *
	 * @param string $register The register id, uuid or slug.
	 *
	 * @return ObjectEntity An unsaved object that only names the register.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function inRegister(string $register): ObjectEntity {
		$probe = new ObjectEntity();
		$probe->setRegister($register);

		return $probe;
	}//end inRegister()
}//end class
