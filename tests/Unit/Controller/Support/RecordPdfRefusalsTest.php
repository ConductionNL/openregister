<?php

/**
 * Tests for RecordPdfRefusals: the refusals and file name of the record PDF export.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\RecordPdfRefusals;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(RecordPdfRefusals::class)]
#[UsesClass(RegisterNotFoundException::class)]
final class RecordPdfRefusalsTest extends TestCase {

	public function testAnUnknownFailureIsLoggedAndAnswersWith500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$response = (new RecordPdfRefusals($logger))->forFailure(new RuntimeException('boom'));

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
	}

	public function testAMissingRegisterAnswersWith404WithoutLogging(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = (new RecordPdfRefusals($logger))->forFailure(new RegisterNotFoundException('x'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testTheFileNameIsSafeAndFallsBackToTheId(): void {
		$refusals = new RecordPdfRefusals($this->createMock(LoggerInterface::class));

		$this->assertSame('a-b.pdf', $refusals->filename('a/b', '7'));
		$this->assertSame('id-9.pdf', $refusals->filename(null, 'id 9'));
	}
}
