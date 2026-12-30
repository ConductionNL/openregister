<?php

/**
 * What a refused erasure tells the caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refusal is a 409 that names its rule, carries its reason and adds its context.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRefusedException::class)]
final class ErasureRefusedExceptionTest extends TestCase {

	/**
	 * The rule, the reason and the conflict status come back as given.
	 *
	 * @return void
	 */
	public function testItKeepsRuleReasonAndConflictStatus(): void {
		$previous  = new RuntimeException('underlying');
		$exception = new ErasureRefusedException(
			rule: 'PREVIEW_STALE',
			reason: 'The preview is older than the data.',
			previous: $previous
		);

		$this->assertSame('PREVIEW_STALE', $exception->getRule());
		$this->assertSame('The preview is older than the data.', $exception->getMessage());
		$this->assertSame(409, $exception->getStatusCode());
		$this->assertSame(409, $exception->getCode());
		$this->assertSame($previous, $exception->getPrevious());
	}//end testItKeepsRuleReasonAndConflictStatus()

	/**
	 * Without context the body holds only the error code, the rule and the message.
	 *
	 * @return void
	 */
	public function testTheBodyWithoutContext(): void {
		$exception = new ErasureRefusedException(rule: 'NO_APPROVAL', reason: 'Not approved yet.');

		$this->assertSame(
			['error' => 'ERASURE_REFUSED', 'rule' => 'NO_APPROVAL', 'message' => 'Not approved yet.'],
			$exception->toResponseBody()
		);
	}//end testTheBodyWithoutContext()

	/**
	 * Context keys are added after the fixed ones, and win when they share a key.
	 *
	 * @return void
	 */
	public function testContextIsMergedIntoTheBody(): void {
		$exception = new ErasureRefusedException(
			rule: 'COUNTS_CHANGED',
			reason: 'The counts moved.',
			context: ['previewId' => 'p-1', 'expected' => 3, 'message' => 'overridden']
		);

		$this->assertSame(
			[
				'error'     => 'ERASURE_REFUSED',
				'rule'      => 'COUNTS_CHANGED',
				'message'   => 'overridden',
				'previewId' => 'p-1',
				'expected'  => 3,
			],
			$exception->toResponseBody()
		);
	}//end testContextIsMergedIntoTheBody()
}//end class
