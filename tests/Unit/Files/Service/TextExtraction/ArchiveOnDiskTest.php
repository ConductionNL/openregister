<?php

/**
 * ArchiveOnDisk carries an archive's path and MIME type, a plain zip when no type is named.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\ArchiveOnDisk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\ArchiveOnDisk::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ArchiveOnDiskTest extends TestCase {

	public function testANamedTypeIsKept(): void {
		$archive = new ArchiveOnDisk(path: '/tmp/a.zip', archiveType: 'application/x-zip-compressed');

		$this->assertSame('/tmp/a.zip', $archive->path);
		$this->assertSame('application/x-zip-compressed', $archive->archiveType);
	}

	public function testWithoutATypeItIsAPlainZip(): void {
		$this->assertSame('application/zip', (new ArchiveOnDisk(path: '/tmp/b.zip'))->archiveType);
	}
}//end class
