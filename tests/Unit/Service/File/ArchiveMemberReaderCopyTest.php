<?php

/**
 * Unit tests for ArchiveMemberReader::copyOf: the local copy an archive is listed and read from.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\ArchiveMemberReader;
use OCP\ITempManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The copy holds the archive's bytes; a temp manager that gives no file gives no copy.
 */
#[CoversClass(ArchiveMemberReader::class)]
final class ArchiveMemberReaderCopyTest extends TestCase {

	public function testTheCopyHoldsTheBytesOfTheArchive(): void {
		$file = (string)tempnam(sys_get_temp_dir(), 'or-copy-');
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->with('.zip')->willReturn($file);

		$path = (new ArchiveMemberReader(temp: $temp))->copyOf(bytes: 'PK-bytes');

		$this->assertSame($file, $path);
		$this->assertSame('PK-bytes', file_get_contents($file));
		unlink($file);
	}

	public function testNoCopyIsMadeWhenTheTempManagerGivesNoFile(): void {
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturn(false);

		$this->assertNull((new ArchiveMemberReader(temp: $temp))->copyOf(bytes: 'PK-bytes'));
	}
}
