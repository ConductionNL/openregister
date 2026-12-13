<?php

/**
 * Tests for LifecycleEdgeQuestion: the question a lifecycle edge's guard is asked.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeQuestion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The question carries the object and the reader, and narrows to one move's declared inputs.
 */
#[CoversClass(LifecycleEdgeQuestion::class)]
class LifecycleEdgeQuestionTest extends TestCase {

	/**
	 * A fresh question is about no move and offers no declared inputs.
	 *
	 * @return void
	 */
	public function testAFreshQuestionIsAboutNoMove(): void {
		$question = new LifecycleEdgeQuestion(object: ['status' => 'a'], userId: 'jan');

		self::assertSame(['status' => 'a'], $question->object);
		self::assertSame('jan', $question->userId);
		self::assertSame('', $question->action());
		self::assertSame([], $question->declaredInputs());
	}//end testAFreshQuestionIsAboutNoMove()

	/**
	 * Narrowed to a move, the question offers that move's declared inputs; the original is unchanged.
	 *
	 * @return void
	 */
	public function testNarrowingToAMoveYieldsItsDeclaredInputs(): void {
		$question = (new LifecycleEdgeQuestion(object: [], userId: 'jan'))->withDeclared(declared: ['close' => ['resultType'], 'move' => ['note']]);
		$close    = $question->forAction(action: 'close');

		self::assertSame('close', $close->action());
		self::assertSame(['resultType'], $close->declaredInputs());
		self::assertSame([], $question->forAction(action: 'free')->declaredInputs());
		self::assertSame('', $question->action());
		self::assertSame('jan', $close->userId);
	}//end testNarrowingToAMoveYieldsItsDeclaredInputs()
}//end class
