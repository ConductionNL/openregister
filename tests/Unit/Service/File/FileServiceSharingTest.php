<?php

/**
 * Tests for FileServiceSharing.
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

use OCA\OpenRegister\Kernel\Contracts\Files\ShareLinkUrlInterface;
use OCA\OpenRegister\Service\Anonymisation\RedactionReviewGate;
use OCA\OpenRegister\Service\File\FileServicePlatform;
use OCA\OpenRegister\Service\File\FileServiceSharing;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(FileServiceSharing::class)]
#[CoversClass(FileServicePlatform::class)]
class FileServiceSharingTest extends TestCase {

	/**
	 * The sharing value keeps the link builder and the review gate, and the platform hands it on.
	 *
	 * @return void
	 */
	public function testThePlatformHandsOnTheSharingCollaborators(): void {
		$urls = $this->createMock(ShareLinkUrlInterface::class);
		$gate = $this->createMock(RedactionReviewGate::class);

		$platform = new FileServicePlatform(
			logger: $this->createMock(LoggerInterface::class),
			rootFolder: $this->createMock(IRootFolder::class),
			userSession: $this->createMock(IUserSession::class),
			sharing: new FileServiceSharing(shareUrls: $urls, reviewGate: $gate)
		);

		$this->assertSame($urls, $platform->sharing->shareUrls);
		$this->assertSame($gate, $platform->sharing->reviewGate);
	}//end testThePlatformHandsOnTheSharingCollaborators()

	/**
	 * Without a container the review gate stays absent.
	 *
	 * @return void
	 */
	public function testTheReviewGateDefaultsToNone(): void {
		$sharing = new FileServiceSharing(shareUrls: $this->createMock(ShareLinkUrlInterface::class));

		$this->assertNull($sharing->reviewGate);
	}//end testTheReviewGateDefaultsToNone()
}//end class
