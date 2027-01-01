<?php

/**
 * SanitizationPaths carries a run's source and destination path, the same one for an in-place run.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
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
 * @spec openspec/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\Sanitizer\SanitizationPaths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\SanitizationPaths::class)]
final class SanitizationPathsTest extends TestCase {

	public function testKeepsSourceAndDestinationApart(): void {
		$paths = new SanitizationPaths(sourcePath: '/tmp/in.docx', destPath: '/tmp/out.docx');

		$this->assertSame('/tmp/in.docx', $paths->sourcePath);
		$this->assertSame('/tmp/out.docx', $paths->destPath);
	}

	public function testAnInPlaceRunReadsAndWritesTheSamePath(): void {
		$paths = SanitizationPaths::inPlace(path: '/tmp/doc.xlsx');

		$this->assertSame('/tmp/doc.xlsx', $paths->sourcePath);
		$this->assertSame('/tmp/doc.xlsx', $paths->destPath);
		$this->assertEquals(new SanitizationPaths(sourcePath: '/tmp/doc.xlsx', destPath: '/tmp/doc.xlsx'), $paths);
	}
}//end class
