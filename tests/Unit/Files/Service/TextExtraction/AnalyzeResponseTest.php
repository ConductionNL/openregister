<?php

/**
 * Unit tests for AnalyzeResponse: the raw status and body of an analyze call, kept as curl gave them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\AnalyzeResponse::class)]
final class AnalyzeResponseTest extends TestCase {

	public function testAnAnsweredCallKeepsItsStatusAndBody(): void {
		$response = new AnalyzeResponse(status: 200, body: '{"entities":[]}');

		$this->assertSame(200, $response->status);
		$this->assertSame('{"entities":[]}', $response->body);
	}//end testAnAnsweredCallKeepsItsStatusAndBody()

	public function testACallWithoutABodyKeepsFalseAndAStatusIsNotCoerced(): void {
		$response = new AnalyzeResponse(status: '0', body: false);

		$this->assertSame('0', $response->status, 'the status is kept as curl reported it, not cast to an int');
		$this->assertFalse($response->body);
	}//end testACallWithoutABodyKeepsFalseAndAStatusIsNotCoerced()

	public function testTheAnswerCannotBeChangedAfterwards(): void {
		$response = new AnalyzeResponse(status: 422, body: 'bad');

		$this->expectException(Error::class);
		$response->status = 200;
	}//end testTheAnswerCannotBeChangedAfterwards()
}//end class
