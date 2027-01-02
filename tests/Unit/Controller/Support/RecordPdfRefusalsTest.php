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
use OCP\AppFramework\Http\DataDownloadResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

	public function testTheDownloadCarriesThePdfBytesTypeAndName(): void {
		$response = (new RecordPdfRefusals($this->createMock(LoggerInterface::class)))->download('%PDF-1.7 body', 'Zaak 1', 'abc-1');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('%PDF-1.7 body', $response->render());
		$this->assertSame('application/pdf', $response->getHeaders()['Content-Type']);
		$this->assertSame('attachment; filename=Zaak-1.pdf', $response->getHeaders()['Content-Disposition']);
	}

	/**
	 * Record names and ids with the file name each must give.
	 *
	 * @return array<string, array{0: string|null, 1: string, 2: string}>
	 */
	public static function fileNames(): array {
		return [
			'a plain name is kept'                         => ['Report_2026.v2', 'id-1', 'Report_2026.v2.pdf'],
			'unsafe runs become one hyphen'                => ['Zaak  42 / Den Haag', 'id-1', 'Zaak-42-Den-Haag.pdf'],
			'leading and trailing hyphens and dots go'     => ['..-Besluit-..', 'id-1', 'Besluit.pdf'],
			'accented letters are replaced'                => ['Ærøskøbing café', 'id-1', 'r-sk-bing-caf.pdf'],
			'no name falls back to the id'                 => [null, 'zaak 42/a', 'zaak-42-a.pdf'],
			'a name of only unsafe characters uses the id' => ['///***', 'abc-123', 'abc-123.pdf'],
		];
	}

	#[DataProvider('fileNames')]
	public function testTheFileNameIsTheNameMadeSafeElseTheId(?string $name, string $id, string $expected): void {
		$refusals = new RecordPdfRefusals($this->createMock(LoggerInterface::class));

		$this->assertSame($expected, $refusals->filename($name, $id));
	}

	public function testALongNameIsCutTo120CharactersBeforeTheExtension(): void {
		$refusals = new RecordPdfRefusals($this->createMock(LoggerInterface::class));

		$this->assertSame(str_repeat('a', 120) . '.pdf', $refusals->filename(str_repeat('a', 200), 'id'));
	}
}
