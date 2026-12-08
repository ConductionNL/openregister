<?php

/**
 * Direct test of the stand-in object that names a register for the survey readers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

use OCA\OpenRegister\Service\Survey\SurveyRecords;
use OCA\OpenRegister\Service\Survey\SurveyRegisterProbe;
use PHPUnit\Framework\TestCase;

/**
 * Pins SurveyRegisterProbe::in and that SurveyRecords::placeIn answers the same.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
 */
class SurveyRegisterProbeTest extends TestCase {

	/**
	 * The probe is a new, unsaved object naming only the register.
	 *
	 * @return void
	 */
	public function testTheProbeNamesOnlyTheRegister(): void {
		$probe = SurveyRegisterProbe::in(register: 'enquetes');

		$this->assertSame('enquetes', $probe->getRegister());
		$this->assertNull($probe->getId());
		$this->assertNull($probe->getSchema());
		$this->assertNotSame($probe, SurveyRegisterProbe::in(register: 'enquetes'));
	}//end testTheProbeNamesOnlyTheRegister()

	/**
	 * The records' placeIn is an alias.
	 *
	 * @return void
	 */
	public function testPlaceInIsAnAlias(): void {
		$this->assertSame('R7', SurveyRecords::placeIn(register: 'R7')->getRegister());
	}//end testPlaceInIsAnAlias()
}//end class
