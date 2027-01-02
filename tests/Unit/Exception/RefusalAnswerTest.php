<?php

/**
 * Unit tests for RefusalAnswer and how a RuleRefusedException reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\RefusalAnswer;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refusal answers 403 without context by default, and carries the status, context and previous it was given.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final class RefusalAnswerTest extends TestCase {
	public function testTheDefaultAnswerIs403WithoutContext(): void {
		$answer = new RefusalAnswer();

		$this->assertSame(403, $answer->statusCode);
		$this->assertSame([], $answer->context);
	}

	public function testARefusalWithoutAnAnswerIs403(): void {
		$refusal = new DestructionRefusedException(rule: 'legal-hold', reason: 'Held.');

		$this->assertSame(403, $refusal->getStatusCode());
		$this->assertSame(403, $refusal->getCode());
		$this->assertSame('legal-hold', $refusal->getRule());
		$this->assertSame('Held.', $refusal->getMessage());
	}

	public function testARefusalCarriesItsAnswerAndPrevious(): void {
		$previous = new RuntimeException('disk full');
		$refusal  = new DestructionRefusedException(
			rule: 'destruction-record-failed',
			reason: 'Could not record.',
			answer: new RefusalAnswer(statusCode: 500, context: ['clocks' => 2]),
			previous: $previous
		);

		$this->assertSame(500, $refusal->getStatusCode());
		$this->assertSame(500, $refusal->getCode());
		$this->assertSame($previous, $refusal->getPrevious());
		$this->assertSame(2, $refusal->toResponseBody()['clocks'] ?? null, 'the context reaches the published refusal');
	}
}
