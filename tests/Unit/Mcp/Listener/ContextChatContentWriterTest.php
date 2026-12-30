<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\ContextChat\ContentProviderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Mcp\Listener\ContextChatContentWriter;
use OCP\ContextChat\IContentManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Removing an object from Context Chat, and staying quiet where Context Chat is missing.
 */
class ContextChatContentWriterTest extends TestCase {

	/**
	 * A removal deletes the object's item from OpenRegister's provider.
	 *
	 * @return void
	 */
	public function testARemovalDeletesTheItem(): void {
		$manager = $this->createMock(originalClassName: IContentManager::class);
		$manager->expects($this->once())->method('deleteContent')
			->with(ContentProviderInterface::APP_ID, ContentProviderInterface::PROVIDER_ID, ['uuid-1']);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(IContentManager::class)->willReturn($manager);

		(new ContextChatContentWriter(container: $container, logger: new NullLogger()))->remove(object: $this->object(uuid: 'uuid-1'));
	}//end testARemovalDeletesTheItem()

	/**
	 * An object without a uuid never resolves Context Chat; an unavailable one is a no-op.
	 *
	 * @return void
	 */
	public function testNothingHappensWithoutAUuidOrContextChat(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		(new ContextChatContentWriter(container: $container, logger: new NullLogger()))->remove(object: $this->object(uuid: null));

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')->willThrowException(new RuntimeException('no context chat'));
		(new ContextChatContentWriter(container: $container, logger: new NullLogger()))->remove(object: $this->object(uuid: 'uuid-2'));
	}//end testNothingHappensWithoutAUuidOrContextChat()

	/**
	 * An object with the given uuid.
	 *
	 * @param string|null $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		return $object;
	}//end object()
}//end class
