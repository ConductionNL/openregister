<?php

/**
 * Direct test of which archive types the extractor opens and which it reports.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\ArchiveMemberReader;
use OCA\OpenRegister\Files\Service\TextExtraction\ArchiveTextExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Files\Service\TextExtraction\PdfExtractor;
use OCA\OpenRegister\Files\Service\TextExtraction\SpreadsheetExtractor;
use OCA\OpenRegister\Service\File\ArchiveMemberEnumerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins ArchiveTextExtractor::opens and ::handles against the static type checks they answer for.
 */
#[CoversClass(ArchiveTextExtractor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ArchiveMemberReader::class)]
final class ArchiveTextExtractorTypesTest extends TestCase {

	/**
	 * MIME types, whether the extractor opens them, and whether it indexes them as an archive.
	 *
	 * @return array<string, array{0: string, 1: bool, 2: bool}>
	 */
	public static function types(): array {
		return [
			'zip' => ['application/zip', true, true],
			'windows zip' => ['application/x-zip-compressed', true, true],
			'tar is reported' => ['application/x-tar', false, true],
			'7z is reported' => ['application/x-7z-compressed', false, true],
			'rar is reported' => ['application/vnd.rar', false, true],
			'a pdf is no archive' => ['application/pdf', false, false],
			'an empty type is no archive' => ['', false, false],
		];
	}//end types()

	/**
	 * The instance questions answer as the static type checks do.
	 *
	 * @param string $mimeType The MIME type.
	 * @param bool   $opens    Whether the extractor opens it.
	 * @param bool   $handles  Whether it is indexed as an archive.
	 *
	 * @return void
	 */
	#[DataProvider('types')]
	public function testAnswersPerType(string $mimeType, bool $opens, bool $handles): void {
		$extractor = new ArchiveTextExtractor(
			$this->createMock(ArchiveMemberEnumerator::class),
			new ArchiveMemberReader(
				$this->createMock(PdfExtractor::class),
				$this->createMock(SpreadsheetExtractor::class),
				$this->createMock(EmlParser::class)
			),
			$this->createMock(LoggerInterface::class),
		);

		$this->assertSame($opens, $extractor->opens(mimeType: $mimeType));
		$this->assertSame($opens, ArchiveTextExtractor::isZip(mimeType: $mimeType));
		$this->assertSame($handles, $extractor->handles(mimeType: $mimeType));
		$this->assertSame($handles, ArchiveTextExtractor::isZip(mimeType: $mimeType) || ArchiveTextExtractor::isUnsupportedArchive(mimeType: $mimeType));
	}//end testAnswersPerType()
}//end class
