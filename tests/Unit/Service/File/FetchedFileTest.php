<?php

/**
 * Unit tests for FetchedFile.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\FetchedFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A file fetched from a URL: its provenance metadata and its readable stream.
 */
#[CoversClass(FetchedFile::class)]
final class FetchedFileTest extends TestCase {
	private function file(string $bytes = 'hello'): FetchedFile {
		return new FetchedFile(
			bytes: $bytes,
			sourceUrl: 'https://example.org/a.txt',
			fetchedAt: '2027-01-01T00:00:00+00:00',
			sha256: hash('sha256', $bytes)
		);
	}

	public function testMetadataCarriesTheProvenanceButNotTheBytes(): void {
		$this->assertSame(
			[
				'sourceUrl' => 'https://example.org/a.txt',
				'fetchedAt' => '2027-01-01T00:00:00+00:00',
				'sha256'    => hash('sha256', 'hello'),
			],
			$this->file()->metadata()
		);
	}

	public function testStreamReadsTheBytesFromTheStart(): void {
		$stream = $this->file('hello world')->stream();

		$this->assertIsResource($stream);
		$this->assertSame(0, ftell($stream));
		$this->assertSame('hello world', stream_get_contents($stream));
		fclose($stream);
	}

	public function testEachCallReturnsAnIndependentStream(): void {
		$file   = $this->file('abc');
		$first  = $file->stream();
		$second = $file->stream();

		fread($first, 2);

		$this->assertSame('abc', stream_get_contents($second));
		fclose($first);
		fclose($second);
	}

	public function testAnEmptyFileGivesAnEmptyStream(): void {
		$stream = $this->file('')->stream();

		$this->assertSame('', stream_get_contents($stream));
		fclose($stream);
	}
}
