<?php

/**
 * The read an owned webhook delivers its object through
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Webhook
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

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Webhook\OwnedObjectReader;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The owner's view of an object, or null when the read fails.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class OwnedObjectReaderTest extends TestCase {

	/**
	 * A container answering the given object operations.
	 *
	 * @param ObjectOperationsInterface $objects The operations.
	 *
	 * @return ContainerInterface
	 */
	private function containerWith(ObjectOperationsInterface $objects): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		return $container;
	}//end containerWith()

	/**
	 * The object is read as the owner, through runAs.
	 *
	 * @return void
	 */
	public function testReadsTheObjectAsTheOwner(): void {
		$owner   = $this->createMock(IUser::class);
		$found   = new \stdClass();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('runAs')
			->with($owner, $this->callback(is_callable(...)))
			->willReturn($found);

		$reader = new OwnedObjectReader(container: $this->containerWith($objects));

		$this->assertSame($found, $reader->read(owner: $owner, target: ['id' => 'u-1', 'register' => 1, 'schema' => 2]));
	}//end testReadsTheObjectAsTheOwner()

	/**
	 * A failing read answers null, so the event is refused.
	 *
	 * @return void
	 */
	public function testFailingReadAnswersNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willThrowException(new \RuntimeException('denied'));

		$reader = new OwnedObjectReader(container: $this->containerWith($objects));

		$this->assertNull($reader->read(owner: $this->createMock(IUser::class), target: ['id' => 'u-1']));
	}//end testFailingReadAnswersNull()
}//end class
