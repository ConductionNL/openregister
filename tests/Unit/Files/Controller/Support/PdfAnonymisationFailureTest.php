<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the PDF anonymisation failure response (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Controller\Support\PdfAnonymisationFailure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A failed PDF anonymisation answers with its reason and diagnostic, 422 for a
 * PDF that cannot be anonymised as it is and 500 for anything else, and is logged.
 */
class PdfAnonymisationFailureTest extends TestCase {

	/**
	 * Each reason and the status it answers with.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function reasons(): array {
		return [
			'encrypted' => [PdfAnonymisationException::REASON_ENCRYPTED_PDF, 422],
			'no text layer' => [PdfAnonymisationException::REASON_TEXT_LAYER_MISSING, 422],
			'validation failed' => [PdfAnonymisationException::REASON_VALIDATION_FAILED, 500],
			'internal error' => [PdfAnonymisationException::REASON_INTERNAL_ERROR, 500],
			'fallback failed too' => [PdfAnonymisationException::REASON_VALIDATION_FAILED_AFTER_FALLBACK, 500],
		];
	}//end reasons()

	/**
	 * The response carries the reason and diagnostic under the matching status.
	 *
	 * @param string $reason The failure reason.
	 * @param int    $status The status it answers with.
	 *
	 * @return void
	 */
	#[DataProvider('reasons')]
	public function testTheResponseNamesTheReason(string $reason, int $status): void {
		$failure  = new PdfAnonymisationFailure(logger: $this->createMock(originalClassName: LoggerInterface::class));
		$response = $failure->respond(exception: new PdfAnonymisationException(reason: $reason, diagnostic: ['page' => 2]), fileId: 41);

		$this->assertSame(expected: $status, actual: $response->getStatus());
		$this->assertSame(
			expected: ['success' => false, 'error' => 'pdf_anonymisation_failed', 'reason' => $reason, 'details' => ['page' => 2]],
			actual: $response->getData()
		);
	}//end testTheResponseNamesTheReason()

	/**
	 * The failure is logged as an error with the file, reason and diagnostic.
	 *
	 * @return void
	 */
	public function testTheFailureIsLogged(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[FileTextController] PDF anonymisation failed',
			$this->callback(
				callback: static fn (array $context): bool => $context['file_id'] === 41
					&& $context['reason'] === PdfAnonymisationException::REASON_ENCRYPTED_PDF
					&& $context['diagnostic'] === ['owner' => 'locked']
			)
		);

		(new PdfAnonymisationFailure(logger: $logger))->respond(
			exception: new PdfAnonymisationException(reason: PdfAnonymisationException::REASON_ENCRYPTED_PDF, diagnostic: ['owner' => 'locked']),
			fileId: 41
		);
	}//end testTheFailureIsLogged()
}//end class
