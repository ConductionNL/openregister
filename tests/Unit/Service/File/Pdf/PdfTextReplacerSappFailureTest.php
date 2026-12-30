<?php

/**
 * PdfTextReplacerSappFailureTest
 *
 * The fail-closed wrappers around SAPP: a load that throws, a replacement
 * that throws, a serialisation that returns nothing, and a haystack that
 * cannot be normalised.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File\Pdf;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck;
use OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfTextReplacer::class)]
#[UsesClass(\OCA\OpenRegister\Exception\PdfAnonymisationException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureInspector::class)]
#[UsesClass(\OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfResidualCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfStructureMeasure::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
class PdfTextReplacerSappFailureTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private PdfTextReplacer $replacer;

	/**
	 * Build the replacer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->replacer = new PdfTextReplacer(logger: $this->logger);
	}//end setUp()

	/**
	 * Call one private method.
	 *
	 * @param string $name The method.
	 * @param mixed  ...$args Its arguments.
	 *
	 * @return mixed
	 */
	private function call(string $name, mixed ...$args): mixed {
		return (new ReflectionMethod($this->replacer, $name))->invoke($this->replacer, ...$args);
	}//end call()

	/**
	 * Call one private method of the residual check the replacer runs.
	 *
	 * @param string $name The method.
	 * @param mixed  ...$args Its arguments.
	 *
	 * @return mixed
	 */
	private function callCheck(string $name, mixed ...$args): mixed {
		$check = new PdfResidualCheck(logger: $this->logger);

		return (new ReflectionMethod($check, $name))->invoke($check, ...$args);
	}//end callCheck()

	/**
	 * A PDF SAPP throws on is wrapped as an internal error at the load stage.
	 *
	 * @return void
	 */
	public function testALoadThatThrowsIsWrapped(): void {
		try {
			$this->call('loadDocument', "%PDF-1.4\n1 0 obj\n<<\nendobj\nstartxref\n9\n%%EOF");
			$this->fail('Expected a PdfAnonymisationException');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame(PdfAnonymisationException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame('Failed to load PDF via SAPP', $e->getMessage());
			$this->assertSame(['stage' => 'load'], $e->getDiagnostic());
			$this->assertNotNull($e->getPrevious());
		}
	}//end testALoadThatThrowsIsWrapped()

	/**
	 * A replacement SAPP throws on is wrapped as an internal error at the replace stage.
	 *
	 * @return void
	 */
	public function testAReplacementThatThrowsIsWrapped(): void {
		$cause = new RuntimeException('boom');
		$doc = $this->createMock(PDFDoc::class);
		$doc->expects($this->once())->method('replace_text_in_document')->with(['Jan' => '[P]'])->willThrowException($cause);

		try {
			$this->call('replaceText', $doc, ['Jan' => '[P]']);
			$this->fail('Expected a PdfAnonymisationException');
		} catch (PdfAnonymisationException $e) {
			$this->assertSame('SAPP replace_text_in_document raised an exception', $e->getMessage());
			$this->assertSame(['stage' => 'replace'], $e->getDiagnostic());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAReplacementThatThrowsIsWrapped()

	/**
	 * A serialisation that yields false or an empty string is refused.
	 *
	 * @return void
	 */
	public function testAnEmptySerialisationIsRefused(): void {
		foreach ([false, ''] as $answer) {
			$doc = $this->createMock(PDFDoc::class);
			$doc->expects($this->once())->method('to_pdf_file_s')->with(true)->willReturn($answer);

			try {
				$this->call('serialise', $doc);
				$this->fail('Expected a PdfAnonymisationException');
			} catch (PdfAnonymisationException $e) {
				$this->assertSame('SAPP to_pdf_file_s returned false/empty', $e->getMessage());
				$this->assertSame(['stage' => 'serialise'], $e->getDiagnostic());
			}
		}
	}//end testAnEmptySerialisationIsRefused()

	/**
	 * A serialised document is handed back as is.
	 *
	 * @return void
	 */
	public function testASerialisationIsReturned(): void {
		$doc = $this->createMock(PDFDoc::class);
		$doc->method('to_pdf_file_s')->willReturn('%PDF-1.4 bytes');

		$this->assertSame('%PDF-1.4 bytes', $this->call('serialise', $doc));
	}//end testASerialisationIsReturned()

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

		$this->assertSame("Jan\xff  Jansen", $this->callCheck('normaliseHaystack', "Jan\xff  Jansen"));
	}//end testAnUnnormalisableHaystackFallsBackToTheRawText()

	/**
	 * Valid text has its whitespace runs collapsed.
	 *
	 * @return void
	 */
	public function testAHaystackHasItsWhitespaceCollapsed(): void {
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame('Jan Jansen woont', $this->callCheck('normaliseHaystack', "Jan \n\t Jansen  woont"));
	}//end testAHaystackHasItsWhitespaceCollapsed()
}//end class
