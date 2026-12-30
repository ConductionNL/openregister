<?php

/**
 * Direct test of the stand-in object a survey read is placed in.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Survey\SurveyPlace;
use OCA\OpenRegister\Service\Survey\SurveyRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins SurveyPlace::inRegister and that SurveyRecords::placeIn answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\Survey\SurveyPlace::class)]
#[CoversClass(\OCA\OpenRegister\Service\Survey\SurveyRecords::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class SurveyPlaceTest extends TestCase {

	/**
	 * The stand-in names the register and nothing else, and is unsaved.
	 *
	 * @return void
	 */
	public function testTheStandInOnlyNamesTheRegister(): void {
		$probe = SurveyPlace::inRegister(register: 'surveys');

		$this->assertSame('surveys', $probe->getRegister());
		$this->assertNull($probe->getSchema());
		$this->assertNull($probe->getId());
		$this->assertNotSame($probe, SurveyPlace::inRegister(register: 'surveys'));
	}//end testTheStandInOnlyNamesTheRegister()

	/**
	 * SurveyRecords::placeIn delegates, so old callers get the same stand-in.
	 *
	 * @return void
	 */
	public function testPlaceInDelegates(): void {
		$this->assertEquals(SurveyPlace::inRegister(register: '7'), SurveyRecords::placeIn(register: '7'));
		$this->assertSame('7', SurveyRecords::placeIn(register: '7')->getRegister());
	}//end testPlaceInDelegates()
}//end class
