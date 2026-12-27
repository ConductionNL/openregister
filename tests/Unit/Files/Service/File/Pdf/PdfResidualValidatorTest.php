<?php

/**
 * PdfResidualValidator: the residual entity check on an anonymised PDF.
 *
 * Parser failures are logged by class, never by message, because the
 * message can quote the document; residual needles are returned to the
 * caller and logged as counts only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualValidator;
use OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan;
use OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualValidator
 * @uses   \OCA\OpenRegister\Files\Service\File\Pdf\ExtractedText
 * @uses   \OCA\OpenRegister\Files\Service\File\Pdf\RedactionPlan
 * @uses   \OCA\OpenRegister\Files\Service\File\Pdf\SerialisedPdf
 * @uses   \OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor
 * @uses   \OCA\OpenRegister\Exception\PdfAnonymisationException
 */
class PdfResidualValidatorTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The validator under test.
	 *
	 * @var PdfResidualValidator
	 */
	private PdfResidualValidator $validator;

	/**
	 * Build the validator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->validator = new PdfResidualValidator(logger: $this->logger);
	}//end setUp()

	/**
	 * A needle still in the output is returned and logged as a count, without its text.
	 *
	 * @return void
	 */
	public function testAResidualNeedleIsReturnedAndLoggedWithoutItsText(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Partial anonymisation'),
			$this->callback(static fn (array $context): bool => $context['stage'] === 'validate.assert'
				&& $context['residual_count'] === 1
				&& str_contains((string)json_encode($context), 'Jansen') === false)
		);

		$residual = $this->validator->validateOutput(
			output: new SerialisedPdf(bytes: self::pdfWithText(text: 'De heer Jansen bezocht het loket.')),
			plan: new RedactionPlan(substitutions: ['Jansen' => '[PERSON: 1]', 'Pietersen' => '[PERSON: 2]'], strict: true)
		);

		$this->assertSame(['Jansen'], $residual);
	}//end testAResidualNeedleIsReturnedAndLoggedWithoutItsText()

	/**
	 * A clean output returns no needles and logs nothing.
	 *
	 * @return void
	 */
	public function testACleanOutputReturnsNothing(): void {
		$this->logger->expects($this->never())->method('warning');

		$residual = $this->validator->validateOutput(
			output: new SerialisedPdf(bytes: self::pdfWithText(text: 'Aanvraag van [PERSON: 1] voor het loket.')),
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]', '' => '[EMPTY: 0]'], strict: true)
		);

		$this->assertSame([], $residual);
	}//end testACleanOutputReturnsNothing()

	/**
	 * A strict run refuses an output that cannot be re-read, with counts only.
	 *
	 * @return void
	 */
	public function testAStrictRunRefusesAnUnreadableOutput(): void {
		$bytes = 'Jan Jansen is not a PDF';

		try {
			$this->validator->validateOutput(
				output: new SerialisedPdf(bytes: $bytes),
				plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: true)
			);
			$this->fail('A strict run must refuse an output it cannot re-read.');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_VALIDATION_FAILED, $e->getReason());
			$this->assertSame(['stage' => 'validate.extract', 'output_bytes' => strlen($bytes)], $e->getDiagnostic());
			$this->assertStringNotContainsString('Jansen', $e->getMessage());
		}
	}//end testAStrictRunRefusesAnUnreadableOutput()

	/**
	 * A lenient run returns an unreadable output unchecked.
	 *
	 * @return void
	 */
	public function testALenientRunSkipsAnUnreadableOutput(): void {
		$residual = $this->validator->validateOutput(
			output: new SerialisedPdf(bytes: 'Jan Jansen is not a PDF'),
			plan: new RedactionPlan(substitutions: ['Jan Jansen' => '[PERSON: 1]'], strict: false)
		);

		$this->assertSame([], $residual);
	}//end testALenientRunSkipsAnUnreadableOutput()

	/**
	 * A parser failure is logged by its class, never its message.
	 *
	 * @return void
	 */
	public function testTheParserFailureIsLoggedWithoutItsMessage(): void {
		$contexts = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message, array $context = []) use (&$contexts): void {
				$contexts[] = $context;
			}
		);

		$result = $this->call('reExtract', new SerialisedPdf(bytes: 'not a pdf: Jane Doe'));

		$this->assertNull($result);
		$logged = array_values(array_filter($contexts, static fn (array $context): bool => ($context['stage'] ?? null) === 'validate.extract'));
		$this->assertCount(1, $logged);
		$this->assertArrayHasKey('parser_exception', $logged[0]);
		$this->assertArrayNotHasKey('parser_exception_msg', $logged[0]);
		$this->assertStringNotContainsString('Jane Doe', (string)json_encode($logged[0]));
	}//end testTheParserFailureIsLoggedWithoutItsMessage()

	/**
	 * Invalid UTF-8 cannot be normalised: the raw extraction is used and the failure logged.
	 *
	 * @return void
	 */
	public function testAnUnnormalisableHaystackFallsBackToTheRawText(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Haystack normalisation failed'),
			$this->callback(static fn (array $context): bool => $context['stage'] === 'validate.normalise' && $context['preg_error'] !== '')
		);

		$this->assertSame("Jan\xff  Jansen", $this->call('normaliseHaystack', "Jan\xff  Jansen"));
	}//end testAnUnnormalisableHaystackFallsBackToTheRawText()

	/**
	 * Valid text has its whitespace runs collapsed.
	 *
	 * @return void
	 */
	public function testAHaystackHasItsWhitespaceCollapsed(): void {
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame('Jan Jansen woont', $this->call('normaliseHaystack', "Jan \n\t Jansen  woont"));
	}//end testAHaystackHasItsWhitespaceCollapsed()

	/**
	 * An invalid-UTF-8 needle is probed as raw bytes; the log names its index, not its text.
	 *
	 * @return void
	 */
	public function testAnUnnormalisableNeedleIsLoggedByIndex(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Needle normalisation failed'),
			$this->callback(static fn (array $context): bool => $context['needle_index'] === 2 && isset($context['preg_error']))
		);

		$this->assertNull($this->call('normaliseNeedle', 2, "Jan\xff"));
	}//end testAnUnnormalisableNeedleIsLoggedByIndex()

	/**
	 * Call one private method.
	 *
	 * @param string $name    The method.
	 * @param mixed  ...$args Its arguments.
	 *
	 * @return mixed
	 */
	private function call(string $name, mixed ...$args): mixed {
		return (new ReflectionMethod($this->validator, $name))->invoke($this->validator, ...$args);
	}//end call()

	/**
	 * A minimal one-page PDF showing one line of Helvetica text.
	 *
	 * @param string $text The text to show.
	 *
	 * @return string The PDF bytes.
	 */
	private static function pdfWithText(string $text): string {
		$stream  = "BT\n/F1 12 Tf\n72 720 Td\n(" . $text . ") Tj\nET\n";
		$objects = [
			1 => "<< /Type /Catalog /Pages 2 0 R >>",
			2 => "<< /Type /Pages /Kids [ 3 0 R ] /Count 1 >>",
			3 => "<< /Type /Page /Parent 2 0 R /MediaBox [ 0 0 612 792 ] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>",
			4 => "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
			5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
		];

		$pdf     = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $oid => $body) {
			$offsets[$oid] = strlen($pdf);
			$pdf          .= $oid . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xrefStart = strlen($pdf);
		$pdf      .= "xref\n0 6\n0000000000 65535 f \n";
		foreach ($offsets as $offset) {
			$pdf .= sprintf("%010d 00000 n \n", $offset);
		}

		return $pdf . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" . $xrefStart . "\n%%EOF\n";
	}//end pdfWithText()
}//end class
