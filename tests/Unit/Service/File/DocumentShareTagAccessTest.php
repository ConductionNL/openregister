<?php

/**
 * Tests for DocumentShareTagAccess.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentShareTagAccess;
use OCA\OpenRegister\Service\File\DocumentStoreMovePlatform;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Share\IManager as IShareManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentShareTagAccess::class)]
#[CoversClass(DocumentStoreMovePlatform::class)]
class DocumentShareTagAccessTest extends TestCase {

	/**
	 * The move platform hands on the share manager and tag mapper it was built with.
	 *
	 * @return void
	 */
	public function testThePlatformHandsOnSharesAndTags(): void {
		$shares = $this->createMock(IShareManager::class);
		$tags   = $this->createMock(ISystemTagObjectMapper::class);

		$platform = new DocumentStoreMovePlatform(
			rootFolder: $this->createMock(IRootFolder::class),
			appConfig: $this->createMock(IAppConfig::class),
			db: $this->createMock(IDBConnection::class),
			sharing: new DocumentShareTagAccess(shares: $shares, tags: $tags)
		);

		$this->assertSame($shares, $platform->sharing->shares);
		$this->assertSame($tags, $platform->sharing->tags);
	}//end testThePlatformHandsOnSharesAndTags()
}//end class
