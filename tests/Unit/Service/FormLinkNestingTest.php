<?php

/**
 * FormLinkNestingTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\FormLinkNesting;
use PHPUnit\Framework\TestCase;

/**
 * Tests the linked-forms nesting moved out of FormLinkService.
 */
class FormLinkNestingTest extends TestCase {

	/**
	 * A submission lands under its linked form's row; the forms keep their order.
	 *
	 * @return void
	 */
	public function testSubmissionNestsUnderItsLinkedForm(): void {
		$byForm = [
			7 => ['formId' => 7, 'title' => 'Intake', 'submissions' => []],
			9 => ['formId' => 9, 'title' => 'Exit', 'submissions' => []],
		];
		$submission = ['objectUuid' => 'o-1', 'registerId' => 2, 'formId' => 9, 'submissionId' => 31];

		$nested = (new FormLinkNesting())->nested(byForm: $byForm, submissions: [$submission]);

		$this->assertSame([7, 9], array_column($nested, 'formId'));
		$this->assertSame([], $nested[0]['submissions']);
		$this->assertSame([$submission], $nested[1]['submissions']);
		$this->assertArrayNotHasKey('synthetic', $nested[1]);
	}//end testSubmissionNestsUnderItsLinkedForm()

	/**
	 * A submission whose form has no form-level link gets one synthetic parent, shared by its siblings.
	 *
	 * @return void
	 */
	public function testUnlinkedFormGetsOneSyntheticParent(): void {
		$first = [
			'objectUuid' => 'o-1',
			'registerId' => 2,
			'schemaId'   => 3,
			'formId'     => 5,
			'formHash'   => 'abc',
			'title'      => 'Survey',
			'submissionId' => 40,
		];
		$second = ['objectUuid' => 'o-1', 'registerId' => 2, 'formId' => 5, 'submissionId' => 41];

		$nested = (new FormLinkNesting())->nested(byForm: [], submissions: [$first, $second]);

		$this->assertCount(1, $nested);
		$parent = $nested[0];
		$this->assertTrue($parent['synthetic']);
		$this->assertNull($parent['id']);
		$this->assertSame('o-1', $parent['objectUuid']);
		$this->assertSame(2, $parent['registerId']);
		$this->assertSame(3, $parent['schemaId']);
		$this->assertSame(5, $parent['formId']);
		$this->assertSame('abc', $parent['formHash']);
		$this->assertSame('Survey', $parent['title']);
		$this->assertSame([$first, $second], $parent['submissions']);
	}//end testUnlinkedFormGetsOneSyntheticParent()
}//end class
