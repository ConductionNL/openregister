<?php

/**
 * Which required property a save still leaves unanswered.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\Support\RequiredFieldAnswers;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Listener\Support\RequiredFieldAnswers
 */
class RequiredFieldAnswersTest extends TestCase {

	/**
	 * Absent, null, blank strings and empty lists are unanswered; the first such property is returned.
	 *
	 * @return void
	 */
	public function testTheFirstEmptyRequiredPropertyIsReturned(): void {
		$answers = new RequiredFieldAnswers();

		$this->assertSame('b', $answers->firstUnanswered(required: ['a', 'b', 'c'], data: ['a' => 'x', 'b' => '  ']));
		$this->assertSame('a', $answers->firstUnanswered(required: ['a'], data: ['a' => null]));
		$this->assertSame('a', $answers->firstUnanswered(required: ['a'], data: ['a' => []]));
		$this->assertSame('a', $answers->firstUnanswered(required: ['a'], data: []));
	}//end testTheFirstEmptyRequiredPropertyIsReturned()

	/**
	 * Zero and false are answers, and so is a property recorded as not supplied with a reason.
	 *
	 * @return void
	 */
	public function testZeroFalseAndARecordedReasonCountAsAnswered(): void {
		$answers = new RequiredFieldAnswers();

		$this->assertNull($answers->firstUnanswered(required: ['n', 'f'], data: ['n' => 0, 'f' => false]));
		$this->assertNull($answers->firstUnanswered(required: ['a'], data: [Schema::NOT_SUPPLIED_KEY => ['a' => 'unknown']]));
		$this->assertSame('a', $answers->firstUnanswered(required: ['a'], data: [Schema::NOT_SUPPLIED_KEY => ['a' => '']]));
		$this->assertSame('a', $answers->firstUnanswered(required: ['a'], data: [Schema::NOT_SUPPLIED_KEY => 'a']));
		$this->assertNull($answers->firstUnanswered(required: [], data: []));
	}//end testZeroFalseAndARecordedReasonCountAsAnswered()
}//end class
