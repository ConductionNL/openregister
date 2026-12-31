<?php

/**
 * DeferredEntryStore: a first take creates the folder, and an aside that is no entry is dropped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deferral
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Deferral;

use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Deferral\DeferredEntryStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DeferredEntryStoreTakeTest extends TestCase {

	/**
	 * The folder is made when it is not there yet; an aside whose content is no
	 * entry is deleted and reads as nothing.
	 *
	 * @return void
	 */
	public function testAnAsideThatIsNoEntryIsDroppedFromANewFolder(): void {
		$id   = str_repeat('a1', 16);
		$file = $this->createMock(ISimpleFile::class);
		$file->method('getContent')->willReturn('"just text"');
		$file->expects($this->once())->method('delete');
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->expects($this->once())->method('getFile')->with($id.'.json')->willReturn($file);
		$appData = $this->createMock(IAppData::class);
		$appData->expects($this->once())->method('getFolder')->willThrowException(new NotFoundException('none yet'));
		$appData->expects($this->once())->method('newFolder')->willReturn($folder);
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->with('openregister')->willReturn($appData);

		$this->assertNull((new DeferredEntryStore($factory))->take([DeferredEntryStore::ASIDE_KEY => $id]));
	}//end testAnAsideThatIsNoEntryIsDroppedFromANewFolder()
}//end class
