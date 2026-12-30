<?php

/**
 * RenderObject marker guards: no container, no uuid, a failing lookup, a page row without a schema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RenderReadExtensions;
use OCA\OpenRegister\Service\Object\RenderRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * A marker lookup never takes out rendering: without a container or a uuid nothing is asked, and a
 * lookup that throws is logged at debug level and leaves the entity unmarked.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class RenderObjectMarkerGuardsTest extends TestCase {

	/**
	 * Without a container neither marker is looked up.
	 *
	 * @return void
	 */
	public function testWithoutAContainerNoMarkerIsLookedUp(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('debug');
		$handler = $this->handler(container: null, logger: $logger);
		$entity  = $this->entity(uuid: 'a1');

		$this->call(handler: $handler, method: 'applyWatcherMarkers', entity: $entity);
		$this->call(handler: $handler, method: 'applyReadStateMarkers', entity: $entity);

		$this->assertNull(actual: $entity->getWatching());
		$this->assertNull(actual: $entity->getUnread());
	}//end testWithoutAContainerNoMarkerIsLookedUp()

	/**
	 * An entity without a uuid is not looked up.
	 *
	 * @return void
	 */
	public function testAnEntityWithoutAUuidIsNotLookedUp(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$handler = $this->handler(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$entity  = $this->entity(uuid: '');

		$this->call(handler: $handler, method: 'applyWatcherMarkers', entity: $entity);
		$this->call(handler: $handler, method: 'applyReadStateMarkers', entity: $entity);

		$this->assertNull(actual: $entity->getWatching());
		$this->assertNull(actual: $entity->getUnread());
	}//end testAnEntityWithoutAUuidIsNotLookedUp()

	/**
	 * A lookup that throws is logged at debug level and leaves the entity unmarked.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndLeavesTheEntityUnmarked(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('store down'));
		$logged = [];
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message) use (&$logged): void {
				$logged[] = $message;
			}
		);
		$handler = $this->handler(container: $container, logger: $logger);
		$entity  = $this->entity(uuid: 'a1');

		$this->call(handler: $handler, method: 'applyWatcherMarkers', entity: $entity);
		$this->call(handler: $handler, method: 'applyReadStateMarkers', entity: $entity);

		$this->assertSame(
			expected: [
				'[RenderObject] watcher markers skipped for a1: store down',
				'[RenderObject] read state markers skipped for a1: store down',
			],
			actual: $logged
		);
		$this->assertNull(actual: $entity->getWatching());
		$this->assertNull(actual: $entity->getUnread());
	}//end testAFailingLookupIsLoggedAndLeavesTheEntityUnmarked()

	/**
	 * A page row that is no object, or has no schema, has no schema to extend from.
	 *
	 * @return void
	 */
	public function testARowWithoutASchemaHasNoSchema(): void {
		$handler = $this->handler(container: null, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$method  = new ReflectionMethod(objectOrMethod: RenderObject::class, method: 'entitySchemaOf');

		$this->assertNull(actual: $method->invoke($handler, ['uuid' => 'a1']));
		$this->assertNull(actual: $method->invoke($handler, $this->entity(uuid: 'a1')));
	}//end testARowWithoutASchemaHasNoSchema()

	/**
	 * A RenderObject with only its runtime set.
	 *
	 * @param ContainerInterface|null $container The container, if any.
	 * @param LoggerInterface         $logger    The logger.
	 *
	 * @return RenderObject
	 */
	private function handler(?ContainerInterface $container, LoggerInterface $logger): RenderObject {
		$handler = (new ReflectionClass(objectOrClass: RenderObject::class))->newInstanceWithoutConstructor();
		$runtime = new RenderRuntime(logger: $logger, extensions: new RenderReadExtensions(), container: $container);
		\Closure::bind(
			function (RenderRuntime $runtime): void {
				$this->runtime = $runtime;
			},
			$handler,
			RenderObject::class
		)($runtime);

		return $handler;
	}//end handler()

	/**
	 * An entity with a uuid and no schema.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $uuid): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);

		return $entity;
	}//end entity()

	/**
	 * Call a private marker method.
	 *
	 * @param RenderObject $handler The handler.
	 * @param string       $method  The method.
	 * @param ObjectEntity $entity  The entity.
	 *
	 * @return void
	 */
	private function call(RenderObject $handler, string $method, ObjectEntity $entity): void {
		(new ReflectionMethod(objectOrMethod: RenderObject::class, method: $method))->invoke($handler, $entity);
	}//end call()
}//end class
