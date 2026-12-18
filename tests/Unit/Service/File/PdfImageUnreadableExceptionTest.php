<?php

/**
 * The refusal a PDF image read raises before it is tied to a region.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\PdfImageUnreadableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The reason is both the exception's own field and its message.
 */
#[CoversClass(PdfImageUnreadableException::class)]
final class PdfImageUnreadableExceptionTest extends TestCase {

	/**
	 * The reason a read cannot go on is kept and shown as the message.
	 *
	 * @return void
	 */
	public function testTheReasonIsKeptAndIsTheMessage(): void {
		$e = new PdfImageUnreadableException(reason: 'page 2 holds 0 images.');

		self::assertInstanceOf(expected: RuntimeException::class, actual: $e);
		self::assertSame(expected: 'page 2 holds 0 images.', actual: $e->reason);
		self::assertSame(expected: 'page 2 holds 0 images.', actual: $e->getMessage());
	}//end testTheReasonIsKeptAndIsTheMessage()
}//end class
