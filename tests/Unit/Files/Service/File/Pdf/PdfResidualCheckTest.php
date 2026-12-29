<?php

/**
 * PdfResidualCheckTest
 *
 * Unit tests for the residual check of a redacted PDF.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck;
use OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan;
use OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins which needles survive in a PDF's text, the PII-free log line and the strict refusal.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
class PdfResidualCheckTest extends TestCase {

	/**
	 * Skip when the PDF libraries are not installed.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (class_exists(\Smalot\PdfParser\Parser::class) === false) {
			$this->markTestSkipped('smalot/pdfparser is not installed in this environment.');
		}
	}//end setUp()

	/**
	 * The PDF whose text holds "Simply a PDF Parser".
	 *
	 * @return SerialisedPdf The fixture as serialised output.
	 */
	private function fixture(): SerialisedPdf {
		$bytes = (string) file_get_contents(filename: __DIR__ . '/../../../../../fixtures/pdf/testdoc.pdf');

		return new SerialisedPdf(bytes: $bytes, replaceStats: ['streams_scanned' => 4, 'streams_modified' => 1]);
	}//end fixture()

	/**
	 * A needle still in the text is returned, an absent one and an empty one are not, and the log carries counts only.
	 *
	 * @return void
	 */
	public function testReturnsOnlyTheNeedlesStillInTheText(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains('residual entity text'),
			self::callback(static function (array $context): bool {
				return $context['residual_count'] === 1
					&& $context['streams_scanned'] === 4
					&& in_array('Simply a PDF Parser', $context, true) === false;
			})
		);

		$residual = (new PdfResidualCheck(logger: $logger))->validate(
			output: $this->fixture(),
			plan: new RedactionPlan(
				substitutions: ['Simply a PDF Parser' => '[X]', 'Jan Jansen' => '[Y]', '' => '[Z]'],
				strict: false
			)
		);

		self::assertSame(['Simply a PDF Parser'], $residual);
	}//end testReturnsOnlyTheNeedlesStillInTheText()

	/**
	 * A needle split over whitespace is still found, because both sides are whitespace-normalised.
	 *
	 * @return void
	 */
	public function testFindsANeedleAcrossWhitespaceDifferences(): void {
		$residual = (new PdfResidualCheck(logger: $this->createMock(LoggerInterface::class)))->validate(
			output: $this->fixture(),
			plan: new RedactionPlan(substitutions: ["Simply  a\nPDF Parser" => '[X]'], strict: false)
		);

		self::assertSame(["Simply  a\nPDF Parser"], $residual);
	}//end testFindsANeedleAcrossWhitespaceDifferences()

	/**
	 * Output the parser cannot read: lenient returns nothing and logs, strict refuses.
	 *
	 * @return void
	 */
	public function testUnreadableOutputIsRefusedWhenStrictAndLoggedWhenLenient(): void {
		$unreadable = new SerialisedPdf(bytes: 'not a pdf');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(self::stringContains('re-extraction skipped'));
		$lenient = (new PdfResidualCheck(logger: $logger))->validate(
			output: $unreadable,
			plan: new RedactionPlan(substitutions: ['Jan' => '[X]'], strict: false)
		);
		self::assertSame([], $lenient);

		try {
			(new PdfResidualCheck(logger: $this->createMock(LoggerInterface::class)))->validate(
				output: $unreadable,
				plan: new RedactionPlan(substitutions: ['Jan' => '[X]'], strict: true)
			);
			self::fail('A strict run must refuse output it cannot re-read.');
		} catch (PdfAnonymisationException $e) {
			self::assertSame(PdfAnonymisationException::REASON_VALIDATION_FAILED, $e->getReason());
		}
	}//end testUnreadableOutputIsRefusedWhenStrictAndLoggedWhenLenient()
}//end class
