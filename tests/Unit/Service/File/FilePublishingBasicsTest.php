<?php

/**
 * Tests for FilePublishingBasics.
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

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Service\File\FilePublishingBasics;
use OCA\OpenRegister\Service\File\FilePublishingHandler;
use OCA\OpenRegister\Service\File\PublishedDigestInterface;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

#[CoversClass(FilePublishingBasics::class)]
class FilePublishingBasicsTest extends TestCase {

	/**
	 * The value hands back the four collaborators it was built with.
	 *
	 * @return void
	 */
	public function testItKeepsTheFourCollaborators(): void {
		$finder    = $this->createMock(MagicObjectFinderInterface::class);
		$files     = $this->createMock(FileMapperInterface::class);
		$logger    = $this->createMock(LoggerInterface::class);
		$container = $this->createMock(IServerContainer::class);

		$basics = new FilePublishingBasics($finder, $files, $logger, $container);

		$this->assertSame($finder, $basics->objectEntityMapper);
		$this->assertSame($files, $basics->fileMapper);
		$this->assertSame($logger, $basics->logger);
		$this->assertSame($container, $basics->container);
	}//end testItKeepsTheFourCollaborators()

	/**
	 * The handler's constructor takes the value and the digest recorder: two parameters, within the bound of four.
	 *
	 * @return void
	 */
	public function testTheHandlerTakesTheValueAndTheDigests(): void {
		$parameters = (new ReflectionClass(FilePublishingHandler::class))->getConstructor()->getParameters();
		$types      = array_map(static fn ($parameter): string => (string)$parameter->getType(), $parameters);

		$this->assertSame([FilePublishingBasics::class, PublishedDigestInterface::class], $types);
	}//end testTheHandlerTakesTheValueAndTheDigests()
}//end class
