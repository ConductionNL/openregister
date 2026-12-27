<?php

/**
 * Tests for writing an object's Context Chat content item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\Listener\ContextChatContentWriter;
use OCP\ContextChat\ContentItem;
use OCP\ContextChat\IContentManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Scalar, readable properties become the text; a missing manager writes nothing.
 */
final class ContextChatContentWriterTest extends TestCase {

	/**
	 * The item carries the title, the scalar non-writeOnly fields and the audience.
	 *
	 * @return void
	 */
	public function testSubmitBuildsTheItem(): void {
		$items   = [];
		$manager = $this->createMock(IContentManager::class);
		$manager->method('submitContent')->willReturnCallback(
			function (string $appId, array $submitted) use (&$items): void {
				$items = $submitted;
			}
		);
		$manager->expects($this->once())->method('deleteContent')->with('openregister', $this->anything(), ['u-1']);
		$writer = new ContextChatContentWriter(container: $this->container(manager: $manager), logger: new NullLogger());
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['name' => 'Case 1', 'secret' => 'x', 'nested' => ['a' => 1], 'count' => 3]);
		$schema = $this->createMock(Schema::class);
		$schema->method('getWriteOnlyProperties')->willReturn(['secret']);

		$writer->submit(object: $object, schema: $schema, audience: ['alice']);
		$writer->remove(object: $object);

		$this->assertCount(1, $items);
		$this->assertInstanceOf(ContentItem::class, $items[0]);
		$this->assertSame('Case 1', $items[0]->title);
		$this->assertSame('id: u-1'.PHP_EOL.'name: Case 1'.PHP_EOL.'count: 3', $items[0]->content);
		$this->assertSame(['alice'], $items[0]->users);
	}//end testSubmitBuildsTheItem()

	/**
	 * Without a resolvable content manager nothing is written and nothing throws.
	 *
	 * @return void
	 */
	public function testUnavailableManagerWritesNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no context chat'));
		$writer = new ContextChatContentWriter(container: $container, logger: new NullLogger());
		$object = new ObjectEntity();
		$object->setUuid('u-1');

		$writer->submit(object: $object, schema: new Schema(), audience: ['alice']);
		$writer->remove(object: $object);
		$this->addToAssertionCount(1);
	}//end testUnavailableManagerWritesNothing()

	/**
	 * A container that hands out the given content manager.
	 *
	 * @param IContentManager $manager The manager.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(IContentManager $manager): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($manager);
		return $container;
	}//end container()
}//end class
