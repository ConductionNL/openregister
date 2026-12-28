<?php

/**
 * A file's copy goes under the same name in the target folder.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentFileVersions;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;

final class DocumentFileVersionsTest extends TestCase {

	public function testAFileVersionsSlotUsesTheFileName(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('rapport.pdf');
		$parent = $this->createMock(Folder::class);

		$slot = (new DocumentFileVersions(file: $file, versions: []))->slotIn(parent: $parent);

		$this->assertSame('rapport.pdf', $slot->name);
		$this->assertSame($parent, $slot->parent);
	}
}
