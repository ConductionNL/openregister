<?php

/**
 * Eight exceptions whose sentence is fixed or built from what they are
 * given: connection reports, exchange keys, note replies and edits, an
 * unknown erasure preview and an image region that could not be redacted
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

use OCA\OpenRegister\Exception\InvalidNoteParentException;
use OCA\OpenRegister\Exception\NoteEditForbiddenException;
use OCA\OpenRegister\Exception\NoteWriteRefusedException;
use OCA\OpenRegister\Service\Connection\ConnectionRegistryMissingException;
use OCA\OpenRegister\Service\Connection\ConnectionReportForbiddenException;
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\ExportKeyException;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewUnknownException;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRefusedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Each exception's sentence, status and parent, tested on the exception
 * itself rather than through the callers that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class FixedSentenceExceptionsTest extends TestCase {

	/**
	 * The exceptions built without arguments, with the sentence each reads.
	 *
	 * @return array<string, array{0: Throwable, 1: string}>
	 */
	public static function fixedSentences(): array {
		return [
			'report forbidden'  => [new ConnectionReportForbiddenException(), 'Only administrators can create or change a connection report.'],
			'registry missing'  => [new ConnectionRegistryMissingException(), 'integriq is not installed, so there are no connection rows to report on'],
			'export key'        => [new ExportKeyException(), 'This key cannot be used.'],
			'encrypted set'     => [new EncryptedSetException(), 'This file was changed or the key is wrong.'],
			'note reply parent' => [new InvalidNoteParentException(), 'The note you reply to is not on this record.'],
		];
	}//end fixedSentences()

	/**
	 * Each reads its own fixed sentence and nothing else.
	 *
	 * @param Throwable $refusal  The exception.
	 * @param string    $sentence The sentence it reads.
	 *
	 * @return void
	 */
	#[DataProvider('fixedSentences')]
	public function testAFixedRefusalReadsItsSentence(Throwable $refusal, string $sentence): void {
		$this->assertSame($sentence, $refusal->getMessage());
		$this->assertSame(0, $refusal->getCode());
	}//end testAFixedRefusalReadsItsSentence()

	/**
	 * The exchange and note sentences are published as constants, so a
	 * caller can match on them, and the constant is what they read.
	 *
	 * @return void
	 */
	public function testThePublishedSentencesAreTheOnesRead(): void {
		$this->assertSame(ExportKeyException::MESSAGE, (new ExportKeyException())->getMessage());
		$this->assertSame(EncryptedSetException::MESSAGE, (new EncryptedSetException())->getMessage());
		$this->assertSame(InvalidNoteParentException::MESSAGE, (new InvalidNoteParentException())->getMessage());
	}//end testThePublishedSentencesAreTheOnesRead()

	/**
	 * A forbidden note edit is a note-write refusal answered with 403, and
	 * keeps its cause.
	 *
	 * @return void
	 */
	public function testAForbiddenNoteEditIsA403(): void {
		$cause   = new RuntimeException('not the author');
		$refusal = new NoteEditForbiddenException($cause);

		$this->assertInstanceOf(NoteWriteRefusedException::class, $refusal);
		$this->assertSame(403, $refusal->getHttpStatus());
		$this->assertSame(403, $refusal->getCode());
		$this->assertSame($cause, $refusal->getPrevious());
		$this->assertSame(
			'Only the author of a note, or someone who manages this object, can change what it says',
			$refusal->getMessage()
		);
	}//end testAForbiddenNoteEditIsA403()

	/**
	 * An unknown erasure preview is the one erasure refusal that answers 404
	 * instead of 409, under its own rule.
	 *
	 * @return void
	 */
	public function testAnUnknownErasurePreviewIsA404(): void {
		$cause   = new RuntimeException('no row');
		$refusal = new ErasurePreviewUnknownException($cause);

		$this->assertInstanceOf(ErasureRefusedException::class, $refusal);
		$this->assertSame(404, $refusal->getStatusCode());
		$this->assertSame('erasure-preview-unknown', $refusal->getRule());
		$this->assertSame($cause, $refusal->getPrevious());
		$this->assertSame(
			[
				'error'   => 'ERASURE_REFUSED',
				'rule'    => 'erasure-preview-unknown',
				'message' => 'No erasure preview with that identifier exists.',
			],
			$refusal->toResponseBody()
		);
	}//end testAnUnknownErasurePreviewIsA404()

	/**
	 * Without a region, an unburnable image names the file and the reason
	 * and says no copy was written.
	 *
	 * @return void
	 */
	public function testAnUnburnableImageWithoutARegion(): void {
		$refusal = new ImageRegionNotBurnableException('scan.png', 'The image cannot be decoded.');

		$this->assertSame(
			'scan.png could not be redacted: The image cannot be decoded. No anonymised copy was written.',
			$refusal->getMessage()
		);
	}//end testAnUnburnableImageWithoutARegion()

	/**
	 * With a region, the sentence names its type, page and box to four
	 * decimals; a region without a page reads as page 1.
	 *
	 * @return void
	 */
	public function testAnUnburnableImageNamesTheRegion(): void {
		$box     = ['x' => 0.1, 'y' => 0.25, 'w' => 0.5, 'h' => 0.125];
		$onPage  = new ImageRegion(page: 3, box: $box, entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'detector'));
		$noPage  = new ImageRegion(page: null, box: $box, entityType: 'BSN', finding: new RegionFinding(confidence: 0.9, source: 'manual'));
		$first   = new ImageRegionNotBurnableException('scan.png', 'Out of bounds.', $onPage);
		$second  = new ImageRegionNotBurnableException('scan.png', 'Out of bounds.', $noPage);

		$this->assertSame(
			'scan.png could not be redacted (region PERSON on page 3 at x=0.1000 y=0.2500 w=0.5000 h=0.1250): Out of bounds. No anonymised copy was written.',
			$first->getMessage()
		);
		$this->assertStringContainsString('(region BSN on page 1 at', $second->getMessage());
	}//end testAnUnburnableImageNamesTheRegion()
}//end class
