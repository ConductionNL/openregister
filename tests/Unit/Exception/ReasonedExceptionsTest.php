<?php

/**
 * Seven exceptions that carry a reason, cause or field beside their message:
 * view-alert refusals, PDF anonymisation, erasure, export size, an unavailable
 * provider and a refused job run
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Exception\InvalidViewAlertException;
use OCA\OpenRegister\Exception\JobRunRefusedException;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Exception\ViewAlertRecipientException;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRefusedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each exception's message, status and machine-readable part, tested on the
 * exception itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ReasonedExceptionsTest extends TestCase {

	/**
	 * An invalid view alert is a 422 on its field with no details.
	 *
	 * @return void
	 */
	public function testAnInvalidViewAlertIsA422OnItsField(): void {
		$exception = new InvalidViewAlertException('alert.threshold', 'alert.threshold must be a number.');

		$this->assertSame('alert.threshold', $exception->getField());
		$this->assertSame('alert.threshold must be a number.', $exception->getMessage());
		$this->assertSame(422, $exception->getStatus());
		$this->assertSame([], $exception->getDetails());
	}//end testAnInvalidViewAlertIsA422OnItsField()

	/**
	 * A refused recipient is a 403 on `alert.recipients` naming everyone
	 * refused, in the sentence and the details.
	 *
	 * @return void
	 */
	public function testARefusedRecipientIsA403NamingTheRecipients(): void {
		$exception = new ViewAlertRecipientException(['ines', 'anneli']);

		$this->assertInstanceOf(InvalidViewAlertException::class, $exception);
		$this->assertSame('alert.recipients', $exception->getField());
		$this->assertSame(403, $exception->getStatus());
		$this->assertSame(['ines', 'anneli'], $exception->getRecipients());
		$this->assertSame(['recipients' => ['ines', 'anneli']], $exception->getDetails());
		$this->assertStringEndsWith('Refused: ines, anneli', $exception->getMessage());
		$this->assertStringStartsWith('alert.recipients: every recipient must be able to read this view', $exception->getMessage());
	}//end testARefusedRecipientIsA403NamingTheRecipients()

	/**
	 * Reasons a PDF anonymisation can fail on, each read back.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function pdfReasons(): array {
		return [
			'encrypted'               => [PdfAnonymisationException::REASON_ENCRYPTED_PDF],
			'no text layer'           => [PdfAnonymisationException::REASON_TEXT_LAYER_MISSING],
			'validation'              => [PdfAnonymisationException::REASON_VALIDATION_FAILED],
			'internal'                => [PdfAnonymisationException::REASON_INTERNAL_ERROR],
			'validation after fallback' => [PdfAnonymisationException::REASON_VALIDATION_FAILED_AFTER_FALLBACK],
		];
	}//end pdfReasons()

	/**
	 * Without a message the reason becomes the sentence; with one, the
	 * message wins and the reason stays readable.
	 *
	 * @param string $reason The failure reason.
	 *
	 * @return void
	 */
	#[DataProvider('pdfReasons')]
	public function testAPdfFailureDefaultsToItsReason(string $reason): void {
		$this->assertSame('PDF anonymisation failed: '.$reason, (new PdfAnonymisationException($reason))->getMessage());

		$previous  = new RuntimeException('qpdf exited 2');
		$described = new PdfAnonymisationException($reason, 'The document is password protected.', ['pages' => 3], $previous);

		$this->assertSame('The document is password protected.', $described->getMessage());
		$this->assertSame($reason, $described->getReason());
		$this->assertSame(['pages' => 3], $described->getDiagnostic());
		$this->assertSame($previous, $described->getPrevious());
		$this->assertSame(0, $described->getCode());
	}//end testAPdfFailureDefaultsToItsReason()

	/**
	 * A refused erasure is a 409 naming the rule, and its context joins the
	 * body after the three fixed keys.
	 *
	 * @return void
	 */
	public function testARefusedErasureIsA409NamingTheRule(): void {
		$exception = new ErasureRefusedException('legal-hold', 'The record is under legal hold.', ['holdUntil' => '2031-01-01']);

		$this->assertSame(409, $exception->getStatusCode());
		$this->assertSame('legal-hold', $exception->getRule());
		$this->assertSame(
			['error' => 'ERASURE_REFUSED', 'rule' => 'legal-hold', 'message' => 'The record is under legal hold.', 'holdUntil' => '2031-01-01'],
			$exception->toResponseBody()
		);
		$this->assertSame(
			['error' => 'ERASURE_REFUSED', 'rule' => 'retention', 'message' => 'Kept for retention.'],
			(new ErasureRefusedException('retention', 'Kept for retention.'))->toResponseBody()
		);
	}//end testARefusedErasureIsA409NamingTheRule()

	/**
	 * A too-large export names the row count and the maximum, and maps to a
	 * 400 through its constant rather than its code.
	 *
	 * @return void
	 */
	public function testATooLargeExportNamesBothCounts(): void {
		$exception = new ExportTooLargeException(12000, 5000);

		$this->assertSame(
			'PDF export row count (12000) exceeds the maximum allowed (5000). Narrow the export with filters or use CSV/Excel export instead.',
			$exception->getMessage()
		);
		$this->assertSame(12000, $exception->getRowCount());
		$this->assertSame(5000, $exception->getMaxRows());
		$this->assertSame(400, ExportTooLargeException::HTTP_STATUS);
		$this->assertSame(0, $exception->getCode());
	}//end testATooLargeExportNamesBothCounts()

	/**
	 * An unavailable provider carries its cause, alone, as its details.
	 *
	 * @return void
	 */
	public function testAnUnavailableProviderCarriesItsCause(): void {
		$previous  = new RuntimeException('connection refused');
		$exception = new ProviderUnavailableException('OpenConnector is not installed.', ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN, $previous);

		$this->assertSame('openconnector-down', $exception->getCause());
		$this->assertSame(['cause' => 'openconnector-down'], $exception->getDetails());
		$this->assertSame('OpenConnector is not installed.', $exception->getMessage());
		$this->assertSame($previous, $exception->getPrevious());
	}//end testAnUnavailableProviderCarriesItsCause()

	/**
	 * The upstream's HTTP status is kept, and only 404 and 410 say the item does not exist.
	 *
	 * @return void
	 */
	public function testAnUnavailableProviderKeepsTheUpstreamStatusAndKnowsNotFound(): void {
		$cause = ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN;
		$seen  = [];
		foreach ([404, 410, 502, null] as $status) {
			$exception = new ProviderUnavailableException(message: 'Upstream answered.', cause: $cause, upstreamStatus: $status);
			$seen[]    = [$exception->getUpstreamStatus(), $exception->isUpstreamNotFound()];
		}

		$this->assertSame(expected: [[404, true], [410, true], [502, false], [null, false]], actual: $seen);
		$this->assertNull(actual: (new ProviderUnavailableException(message: 'down', cause: $cause))->getUpstreamStatus());
	}//end testAnUnavailableProviderKeepsTheUpstreamStatusAndKnowsNotFound()

	/**
	 * A refused job run keeps its reason and details, none by default.
	 *
	 * @return void
	 */
	public function testARefusedJobRunKeepsReasonAndDetails(): void {
		$exception = new JobRunRefusedException('The job is already running.', 'already-running', ['runId' => 'r-1']);

		$this->assertSame('The job is already running.', $exception->getMessage());
		$this->assertSame('already-running', $exception->getReason());
		$this->assertSame(['runId' => 'r-1'], $exception->getDetails());
		$this->assertSame([], (new JobRunRefusedException('No.', 'unknown-job'))->getDetails());
	}//end testARefusedJobRunKeepsReasonAndDetails()
}//end class
