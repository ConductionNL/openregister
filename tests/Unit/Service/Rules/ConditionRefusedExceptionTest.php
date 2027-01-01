<?php

/**
 * A refused rule condition names the condition and the reason, and answers 422.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rules\ConditionRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rules\ConditionRefusedException::class)]
final class ConditionRefusedExceptionTest extends TestCase {

	public function testTheMessageNamesTheConditionAndTheReason(): void {
		$refused = new ConditionRefusedException(conditionName: 'isOverdue', why: 'the date field is empty');

		$this->assertSame('[Rules] condition "isOverdue" could not be resolved: the date field is empty', $refused->getMessage());
		$this->assertSame('isOverdue', $refused->getConditionName());
		$this->assertSame('the date field is empty', $refused->getWhy());
	}

	public function testItAnswersUnprocessableAndKeepsThePreviousError(): void {
		$cause   = new RuntimeException('lookup failed');
		$refused = new ConditionRefusedException(conditionName: 'hasParent', why: 'lookup failed', previous: $cause);

		$this->assertSame(422, $refused->getCode());
		$this->assertSame($cause, $refused->getPrevious());
		$this->assertInstanceOf(RuntimeException::class, $refused);
	}

	public function testWithoutACauseThereIsNoPreviousError(): void {
		$this->assertNull((new ConditionRefusedException(conditionName: 'x', why: 'y'))->getPrevious());
	}
}//end class
