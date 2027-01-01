<?php

/**
 * FormUploadPurgeTailTest: a file in the upload folder that the store did not write is left alone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\FormUploadPurge;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * FormUploadPurge::run() over a file of no known kind.
 */
#[CoversClass(FormUploadPurge::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormUploadPurgeRun::class)]
class FormUploadPurgeTailTest extends TestCase {

	/**
	 * A file that is neither a record, a claim nor stored bytes is not deleted.
	 *
	 * @return void
	 */
	public function testAFileOfNoKnownKindIsLeftAlone(): void {
		$stranger = $this->createMock(ISimpleFile::class);
		$stranger->method('getName')->willReturn('README.txt');
		$stranger->expects($this->never())->method('delete');

		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getDirectoryListing')->willReturn([$stranger]);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_800_000_000);

		$this->assertSame(0, (new FormUploadPurge(time: $time))->run(folder: $folder));
	}//end testAFileOfNoKnownKindIsLeftAlone()
}//end class
