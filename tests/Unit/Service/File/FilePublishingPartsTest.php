<?php

/**
 * FilePublishingPartsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Service\File\FilePublicationGuard;
use OCA\OpenRegister\Service\File\FilePublicShares;
use OCA\OpenRegister\Service\File\FilePublishingBasics;
use OCA\OpenRegister\Service\File\FilePublishingParts;
use OCA\OpenRegister\Service\File\ObjectFilesZip;
use OCA\OpenRegister\Service\File\RedactedCopyCustody;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\IServerContainer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The parts FilePublishingHandler hands its work to.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FilePublishingPartsTest extends TestCase {

	public function testEachPartIsANewInstanceOfItsClass(): void {
		$parts = new FilePublishingParts(
			new FilePublishingBasics(
				$this->createMock(MagicObjectFinderInterface::class),
				$this->createMock(FileMapper::class),
				$this->createMock(LoggerInterface::class),
				$this->createMock(IServerContainer::class)
			),
			$this->createMock(FileHandlerSupportInterface::class)
		);
		$this->assertInstanceOf(FilePublicationGuard::class, $parts->guard());
		$this->assertInstanceOf(FilePublicShares::class, $parts->shares());
		$this->assertInstanceOf(RedactedCopyCustody::class, $parts->custody());
		$this->assertInstanceOf(ObjectFilesZip::class, $parts->zip());
		$this->assertNotSame($parts->shares(), $parts->shares(), 'built per call, so a file service set later is used');
	}
}
