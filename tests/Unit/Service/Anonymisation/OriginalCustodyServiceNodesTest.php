<?php

/**
 * OriginalCustodyService: a file lookup that throws reads as no file, and no file is described as nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Db\OriginalCustodyMapper;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyFiles;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService::class)]
class OriginalCustodyServiceNodesTest extends TestCase {

	/**
	 * The service over a root folder.
	 *
	 * @param IRootFolder $root The root folder.
	 *
	 * @return OriginalCustodyService The service.
	 */
	private function service(IRootFolder $root): OriginalCustodyService {
		return new OriginalCustodyService(
			$this->createMock(OriginalCustodyMapper::class),
			$this->createMock(RedactionSettingsInterface::class),
			new OriginalCustodyFiles($root, $this->createMock(LoggerInterface::class)),
			$this->createMock(ITimeFactory::class)
		);
	}//end service()

	/**
	 * A lookup that throws is no file, and no file has no description.
	 *
	 * @return void
	 */
	public function testAThrowingLookupIsNoFileAndHasNoDescription(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->once())->method('getById')->with(42)->willThrowException(new RuntimeException('storage gone'));
		$service = $this->service($root);

		$this->assertNull((new ReflectionMethod(OriginalCustodyService::class, 'byId'))->invoke($service, 42));
		$this->assertNull((new ReflectionMethod(OriginalCustodyService::class, 'describe'))->invoke($service, null));
	}//end testAThrowingLookupIsNoFileAndHasNoDescription()

	/**
	 * A file is described by its id and path.
	 *
	 * @return void
	 */
	public function testAFileIsDescribedByIdAndPath(): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);
		$file->method('getPath')->willReturn('/openregister/files/Originals/scan.pdf');

		$this->assertSame(
			['fileId' => 42, 'path' => '/openregister/files/Originals/scan.pdf'],
			(new ReflectionMethod(OriginalCustodyService::class, 'describe'))->invoke($this->service($this->createMock(IRootFolder::class)), $file)
		);
	}//end testAFileIsDescribedByIdAndPath()
}//end class
