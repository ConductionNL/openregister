<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Object\DenialQuestion}: the question a denial is looked up for.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DenialQuestion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A question starts without principals or object and is completed by about().
 */
#[CoversClass(DenialQuestion::class)]
#[UsesClass(ObjectEntity::class)]
class DenialQuestionTest extends TestCase {

	/**
	 * A new question holds the block and verb and has no principals and no object yet.
	 *
	 * @return void
	 */
	public function testANewQuestionHoldsTheBlockAndVerbOnly(): void {
		$block    = ['read' => ['editors']];
		$question = new DenialQuestion(authorization: $block, action: 'read');

		$this->assertSame(expected: $block, actual: $question->authorization);
		$this->assertSame(expected: 'read', actual: $question->action);
		$this->assertSame(expected: [], actual: $question->principals);
		$this->assertNull(actual: $question->object);
	}//end testANewQuestionHoldsTheBlockAndVerbOnly()

	/**
	 * about() records who asks about which object and returns the same question for chaining.
	 *
	 * @return void
	 */
	public function testAboutRecordsThePrincipalsAndTheObjectAndReturnsItself(): void {
		$object   = new ObjectEntity();
		$question = new DenialQuestion(authorization: null, action: 'update');

		$returned = $question->about(principals: ['alice', 'group:editors'], object: $object);

		$this->assertSame(expected: $question, actual: $returned);
		$this->assertSame(expected: ['alice', 'group:editors'], actual: $question->principals);
		$this->assertSame(expected: $object, actual: $question->object);
	}//end testAboutRecordsThePrincipalsAndTheObjectAndReturnsItself()

	/**
	 * A question about no object keeps the object empty, so no conditional deny can apply.
	 *
	 * @return void
	 */
	public function testAboutWithoutAnObjectLeavesItEmpty(): void {
		$question = (new DenialQuestion(authorization: null, action: 'read'))->about(principals: ['bob'], object: null);

		$this->assertNull(actual: $question->object);
		$this->assertSame(expected: ['bob'], actual: $question->principals);
	}//end testAboutWithoutAnObjectLeavesItEmpty()
}//end class
