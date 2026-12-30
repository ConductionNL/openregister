<?php

/**
 * One purge pass over the upload store: expired tokens go, live ones and young orphaned bytes stay.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\FormUploadPurge;
use OCA\OpenRegister\Service\Form\FormUploadStore;
use OCA\OpenRegister\Tests\Unit\Service\Form\Fakes\MemoryFolder;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\FormUploadPurge::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormUploadPurgeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormUploadTokenFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormUploadClaims::class)]
class FormUploadPurgeTest extends TestCase {

	private const NOW = 1_760_000_000;

	/**
	 * Hold a token's two files in the folder.
	 */
	private function hold(MemoryFolder $folder, string $token, int $expiresAt): void {
		$folder->newFile($token . '.bin', 'bytes');
		$folder->newFile($token . '.json', (string)json_encode(['formId' => 'f', 'property' => 'p', 'expiresAt' => $expiresAt]));
	}//end hold()

	public function testExpiredTokensAndOldOrphanedBytesGoLiveTokensAndYoungOrphansStay(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$folder = new MemoryFolder('form-uploads');
		$this->hold(folder: $folder, token: str_repeat('a', 32), expiresAt: self::NOW - 1);
		$this->hold(folder: $folder, token: str_repeat('b', 32), expiresAt: self::NOW + 60);
		$folder->newFile(str_repeat('c', 32) . '.bin', 'orphan');
		$folder->getFile(str_repeat('c', 32) . '.bin')->mtime = (self::NOW - FormUploadStore::TTL);
		$folder->newFile(str_repeat('d', 32) . '.bin', 'in flight');
		$folder->getFile(str_repeat('d', 32) . '.bin')->mtime = self::NOW;

		$deleted = (new FormUploadPurge(time: $time))->run(folder: $folder);

		$names = array_map(static fn ($file): string => $file->getName(), $folder->getDirectoryListing());
		sort($names);
		$this->assertSame(2, $deleted);
		$this->assertSame([str_repeat('b', 32) . '.bin', str_repeat('b', 32) . '.json', str_repeat('d', 32) . '.bin'], $names);
	}//end testExpiredTokensAndOldOrphanedBytesGoLiveTokensAndYoungOrphansStay()
}//end class
