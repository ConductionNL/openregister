<?php

/**
 * Tail test for OfficeDocumentSanitizer: a presentation is worked on in a .pptx temporary file.
 *
 * The temporary copy carries the extension of the document's own format, so
 * a PowerPoint presentation is copied to a `.pptx` file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Files\Service\File\Sanitizer\SanitizerInterface;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\ITempManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(OfficeDocumentSanitizer::class)]
#[UsesClass(SanitizationException::class)]
final class OfficeDocumentSanitizerPptxTailTest extends TestCase {

	public function testAPresentationIsCopiedToAPptxTemporaryFile(): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('application/vnd.openxmlformats-officedocument.presentationml.presentation');
		$root = $this->createMock(IRootFolder::class);
		$root->method('getById')->willReturn([$file]);
		$strategy = $this->createMock(SanitizerInterface::class);
		$strategy->method('supports')->willReturn(true);
		$temp = $this->createMock(ITempManager::class);
		// The extension is what this test is about; no file is allocated, so the run stops there.
		$temp->expects($this->once())->method('getTemporaryFile')->with('.pptx')->willReturn(false);

		$this->expectException(SanitizationException::class);
		(new OfficeDocumentSanitizer($root, $temp, new NullLogger(), [$strategy]))->sanitize(11);
	}
}
