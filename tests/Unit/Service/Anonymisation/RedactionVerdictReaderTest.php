<?php

/**
 * RedactionVerdictStore answers the verdict word a copy carries, and null when there is none or it cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/search-dutch-language-quality/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(RedactionVerdictStore::class)]
class RedactionVerdictReaderTest extends TestCase {

	private function store(?string $stored, bool $fails = false): RedactionVerdictStore {
		$metadata = $this->createMock(IFilesMetadata::class);
		$metadata->method('hasKey')->willReturn($stored !== null);
		$metadata->method('getString')->willReturn((string) $stored);
		$manager = $this->createMock(IFilesMetadataManager::class);
		if ($fails === true) {
			$manager->method('getMetadata')->willThrowException(new RuntimeException('no metadata'));
		} else {
			$manager->method('getMetadata')->willReturn($metadata);
		}

		return new RedactionVerdictStore(metadataManager: $manager, logger: $this->createMock(LoggerInterface::class));
	}

	public function testTheStoredVerdictIsAnswered(): void {
		$this->assertSame('clean', $this->store(stored: '{"verdict":"clean","mayBePublished":true}')->verdictOf(fileId: 7));
		$this->assertSame('leaking', $this->store(stored: '{"verdict":"leaking"}')->verdictOf(fileId: 7));
	}

	public function testNoVerdictIsNull(): void {
		$this->assertNull($this->store(stored: null)->verdictOf(fileId: 7));
	}

	public function testUnreadableMetadataIsNull(): void {
		$this->assertNull($this->store(stored: null, fails: true)->verdictOf(fileId: 7));
	}

	public function testNoFileIsNull(): void {
		$this->assertNull($this->store(stored: '{"verdict":"clean"}')->verdictOf(fileId: 0));
	}
}
