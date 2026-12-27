<?php

/**
 * Unit tests for ArchiveListing::firstUnlisted().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\ArchiveListing;
use PHPUnit\Framework\TestCase;

final class ArchiveListingFirstUnlistedTest extends TestCase {
	private function member(string $path, string $status): array {
		return ['path' => $path, 'size' => 1, 'compressedSize' => 1, 'mimeType' => 'text/plain', 'status' => $status, 'depth' => 0];
	}//end member()

	public function testAFullyListedArchiveHasNoUnlistedMember(): void {
		$listing = new ArchiveListing();
		$listing->add($this->member('a.txt', ArchiveListing::LISTED));

		$this->assertNull($listing->firstUnlisted());
	}//end testAFullyListedArchiveHasNoUnlistedMember()

	public function testTheFirstRefusedOrEncryptedMemberIsAnswered(): void {
		$listing = new ArchiveListing();
		$listing->add($this->member('a.txt', ArchiveListing::LISTED));
		$listing->add($this->member('b.bin', ArchiveListing::ENCRYPTED));
		$listing->add($this->member('c.exe', ArchiveListing::REFUSED));

		$this->assertSame('b.bin', $listing->firstUnlisted()['path']);
		$this->assertSame(ArchiveListing::ENCRYPTED, $listing->firstUnlisted()['status']);
	}//end testTheFirstRefusedOrEncryptedMemberIsAnswered()
}//end class
