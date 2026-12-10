<?php

/**
 * Unit tests for the DecisionQuestion value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Decision
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Decision;

use OCA\OpenRegister\Service\Decision\DecisionQuestion;
use OCA\OpenRegister\Service\Decision\ReviewPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The actor, review policy and subject of one decision question. Every constructor argument is carried unchanged.
 */
#[CoversClass(DecisionQuestion::class)]
final class DecisionQuestionValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$actorId = 'alice';
		$policy = (new ReflectionClass(ReviewPolicy::class))->newInstanceWithoutConstructor();
		$subject = ['uuid' => 'abc'];

		$value = new DecisionQuestion(actorId: $actorId, policy: $policy, subject: $subject);

		$this->assertSame($actorId, $value->actorId);
		$this->assertSame($policy, $value->policy);
		$this->assertSame($subject, $value->subject);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
