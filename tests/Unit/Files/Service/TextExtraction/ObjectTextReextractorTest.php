<?php

/**
 * ObjectTextReextractor forces a fresh extraction of one object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\ObjectTextReextractor;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ObjectTextReextractor::class)]
class ObjectTextReextractorTest extends TestCase {

	/**
	 * A re-extraction is an extraction with the force flag on, for the same object.
	 *
	 * @return void
	 */
	public function testAReextractionForcesTheExtractionOfThatObject(): void {
		$service = $this->createMock(TextExtractionService::class);
		$service->expects($this->once())->method('extractObject')->with(42, true);

		(new ObjectTextReextractor($service))->reextractObject(42);
	}//end testAReextractionForcesTheExtractionOfThatObject()

	/**
	 * A failed extraction is passed on to the caller.
	 *
	 * @return void
	 */
	public function testAFailedExtractionIsPassedOn(): void {
		$service = $this->createMock(TextExtractionService::class);
		$service->method('extractObject')->willThrowException(new RuntimeException('no text'));

		$this->expectException(RuntimeException::class);
		(new ObjectTextReextractor($service))->reextractObject(42);
	}//end testAFailedExtractionIsPassedOn()
}//end class
