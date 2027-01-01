<?php

/**
 * RenderObject's optional render steps: when they apply, and that a failing one never fails the read.
 *
 * A render adds file values, the image metadata, read-only properties, retention clocks and
 * the `@self.can` marker when it can. Each of those steps is optional: when its collaborator
 * fails, the object is rendered without it and the failure is logged, never thrown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\RenderContext;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Object\RenderReadExtensions;
use OCA\OpenRegister\Service\Object\RenderRun;
use OCA\OpenRegister\Service\Object\RenderRuntime;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RenderObjectSoftFailuresDirectTest extends TestCase {

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Messages logged, by level.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $logged = ['warning' => [], 'debug' => []];

	/**
	 * A logger that records warnings and debug lines.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug'] as $level) {
			$this->logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[$level][] = $message;
				}
			);
		}
	}//end setUp()

	/**
	 * A renderer with only the given properties set.
	 *
	 * @param ContainerInterface|null $container The container the runtime carries.
	 * @param array<string, mixed> $values Other properties by name.
	 *
	 * @return RenderObject The renderer.
	 */
	private function renderer(?ContainerInterface $container = null, array $values = []): RenderObject {
		$renderer = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
		$values['runtime'] = new RenderRuntime(logger: $this->logger, extensions: new RenderReadExtensions(), container: $container);
		\Closure::bind(
			function (array $values): void {
				foreach ($values as $name => $value) {
					$this->$name = $value;
				}
			},
			$renderer,
			RenderObject::class
		)($values);

		return $renderer;
	}//end renderer()

	/**
	 * Call a private method of the renderer.
	 *
	 * @param RenderObject $renderer The renderer.
	 * @param string $method The method.
	 * @param mixed ...$args Its arguments, by name.
	 *
	 * @return mixed What it returns.
	 */
	private function call(RenderObject $renderer, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(RenderObject::class, $method))->invoke($renderer, ...$args);
	}//end call()

	/**
	 * A render of one entity.
	 *
	 * @param ObjectEntity $entity The entity.
	 * @param Schema|null $schema The schema.
	 * @param bool $rbac Whether access control applies.
	 * @param array|string|null $extend The _extend parameter.
	 *
	 * @return RenderRun The run.
	 */
	private function renderRun(ObjectEntity $entity, ?Schema $schema, bool $rbac = true, array|string|null $extend = []): RenderRun {
		$context = new RenderContext(new RenderSelection($extend, [], [], []), new RenderPreloads(null, null, null), new RenderPath(0, []), $rbac);
		$run = new RenderRun($entity, $context);
		$run->schema = $schema;

		return $run;
	}//end renderRun()

	/**
	 * An entity of schema 7.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setSchema('7');

		return $entity;
	}//end entity()

	/**
	 * A schema whose properties and configuration cannot be read.
	 *
	 * @return Schema The schema.
	 */
	private function brokenSchema(): Schema {
		return new class extends Schema {
			/**
			 * Properties that cannot be read.
			 *
			 * @return array Never returns.
			 */
			public function getProperties(): array {
				throw new Exception('properties broken');
			}//end getProperties()

			/**
			 * A configuration that cannot be read.
			 *
			 * @return array|null Never returns.
			 */
			public function getConfiguration(): ?array {
				throw new Exception('configuration broken');
			}//end getConfiguration()
		};
	}//end brokenSchema()

	/**
	 * A container that answers one id.
	 *
	 * @param string $id The id.
	 * @param mixed $answer The service, or a Throwable to throw.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(string $id, mixed $answer): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $asked) use ($id, $answer): mixed {
				if ($asked !== $id || $answer instanceof \Throwable) {
					throw ($answer instanceof \Throwable ? $answer : new RuntimeException('unexpected ' . $asked));
				}

				return $answer;
			}
		);

		return $container;
	}//end container()

	// ---------------------------------------------------------------- files

	/**
	 * File properties that cannot be rendered leave the entity as it is, with a warning.
	 *
	 * @return void
	 */
	public function testFilePropertiesThatCannotBeRenderedLeaveTheEntity(): void {
		$renderer = $this->renderer(values: ['schemasCache' => [7 => $this->brokenSchema()]]);
		$entity = $this->entity();
		$entity->setObject(['logo' => 12]);
		$before = $entity->getObject();

		$this->assertSame($entity, $this->call($renderer, 'renderFileProperties', entity: $entity));
		$this->assertSame($before, $entity->getObject());
		$this->assertSame(['[RenderObject] Could not render the file properties'], $this->logged['warning']);
	}//end testFilePropertiesThatCannotBeRenderedLeaveTheEntity()

	/**
	 * A file whose size cannot be read counts as empty.
	 *
	 * @return void
	 */
	public function testAFileWithoutReadableSizeCountsAsEmpty(): void {
		$renderer = $this->renderer();
		$broken = $this->createMock(File::class);
		$broken->method('getSize')->willThrowException(new RuntimeException('storage gone'));
		$sized = $this->createMock(File::class);
		$sized->method('getSize')->willReturn(2048);

		$this->assertSame(0, $this->call($renderer, 'fileSizeOf', file: $broken));
		$this->assertSame(2048, $this->call($renderer, 'fileSizeOf', file: $sized));
		$this->assertCount(1, $this->logged['debug']);
		$this->assertStringContainsString('storage gone', $this->logged['debug'][0]);
	}//end testAFileWithoutReadableSizeCountsAsEmpty()

	/**
	 * The object image comes from the configured file property's download url, else its access url.
	 *
	 * @return void
	 */
	public function testTheObjectImageComesFromTheConfiguredFileProperty(): void {
		$schema = new Schema();
		$schema->setConfiguration(['objectImageField' => 'media.logo']);
		$renderer = $this->renderer(values: ['schemasCache' => [7 => $schema]]);

		$entity = $this->entity();
		$entity->setObject(['media' => ['logo' => ['accessUrl' => 'https://a/x', 'downloadUrl' => 'https://d/x']]]);
		$this->call($renderer, 'hydrateMetadataFromFileProperties', entity: $entity);
		$this->assertSame('https://d/x', $entity->getImage());

		$entity = $this->entity();
		$entity->setObject(['media' => ['logo' => ['accessUrl' => 'https://a/y']]]);
		$this->call($renderer, 'hydrateMetadataFromFileProperties', entity: $entity);
		$this->assertSame('https://a/y', $entity->getImage());
	}//end testTheObjectImageComesFromTheConfiguredFileProperty()

	/**
	 * A configuration that cannot be read leaves the image as it was, with a warning.
	 *
	 * @return void
	 */
	public function testAnUnreadableImageConfigurationLeavesTheImage(): void {
		$renderer = $this->renderer(values: ['schemasCache' => [7 => $this->brokenSchema()]]);
		$entity = $this->entity();
		$entity->setImage('kept.png');

		$this->assertSame($entity, $this->call($renderer, 'hydrateMetadataFromFileProperties', entity: $entity));
		$this->assertSame('kept.png', $entity->getImage());
		$this->assertSame(['[RenderObject] Could not hydrate the image metadata from file properties'], $this->logged['warning']);
	}//end testAnUnreadableImageConfigurationLeavesTheImage()

	// ---------------------------------------------------- read-only fields

	/**
	 * The read-only properties are attached for an access-controlled render only, and only when there are any.
	 *
	 * @return void
	 */
	public function testReadOnlyPropertiesAreAttachedWhenThereAreAny(): void {
		$rules = $this->createMock(PropertyRbacHandler::class);
		$rules->method('readOnlyProperties')->willReturnOnConsecutiveCalls(['status'], []);
		$renderer = $this->renderer(values: ['propertyRbacHandler' => $rules]);
		$schema = new Schema();

		$entity = $this->entity();
		$this->call($renderer, 'attachReadOnlyProperties', run: $this->renderRun($entity, $schema), stored: ['status' => 'open']);
		$this->assertSame(['status'], $entity->getReadOnlyProperties());

		$entity = $this->entity();
		$this->call($renderer, 'attachReadOnlyProperties', run: $this->renderRun($entity, $schema), stored: []);
		$this->assertNull($entity->getReadOnlyProperties());
	}//end testReadOnlyPropertiesAreAttachedWhenThereAreAny()

	/**
	 * A render without access control does not ask for read-only properties.
	 *
	 * @return void
	 */
	public function testNoReadOnlyPropertiesWithoutAccessControl(): void {
		$rules = $this->createMock(PropertyRbacHandler::class);
		$rules->expects($this->never())->method('readOnlyProperties');
		$renderer = $this->renderer(values: ['propertyRbacHandler' => $rules]);
		$entity = $this->entity();

		$this->call($renderer, 'attachReadOnlyProperties', run: $this->renderRun($entity, new Schema(), rbac: false), stored: []);
		$this->call($renderer, 'attachReadOnlyProperties', run: $this->renderRun($entity, null), stored: []);

		$this->assertNull($entity->getReadOnlyProperties());
	}//end testNoReadOnlyPropertiesWithoutAccessControl()

	/**
	 * Read-only properties that cannot be resolved are left out, logged at debug.
	 *
	 * @return void
	 */
	public function testUnresolvableReadOnlyPropertiesAreLeftOut(): void {
		$rules = $this->createMock(PropertyRbacHandler::class);
		$rules->method('readOnlyProperties')->willThrowException(new RuntimeException('rules broken'));
		$renderer = $this->renderer(values: ['propertyRbacHandler' => $rules]);
		$entity = $this->entity();

		$this->call($renderer, 'attachReadOnlyProperties', run: $this->renderRun($entity, new Schema()), stored: []);

		$this->assertNull($entity->getReadOnlyProperties());
		$this->assertSame(['[RenderObject] read-only properties could not be resolved for u-1: rules broken'], $this->logged['debug']);
	}//end testUnresolvableReadOnlyPropertiesAreLeftOut()

	// ---------------------------------------------------- retention clocks

	/**
	 * Retention clocks are read for an object with a processing activity or an archive action date.
	 *
	 * @return void
	 */
	public function testRetentionClocksAreAttachedWhenTheObjectHasARetentionBasis(): void {
		$clocks = $this->createMock(RetentionClockService::class);
		$clocks->method('clocksFor')->willReturn([['name' => 'archive', 'due' => '2030-01-01']]);
		$renderer = $this->renderer(container: $this->container(RetentionClockService::class, $clocks));

		$withActivity = $this->entity();
		$withActivity->setProcessingActivityId('pa-1');
		$this->call($renderer, 'applyRetentionClocks', entity: $withActivity);
		$this->assertSame([['name' => 'archive', 'due' => '2030-01-01']], $withActivity->getRetentionClocks());

		$withDate = $this->entity();
		$withDate->setRetention(['archiefactiedatum' => '2030-01-01']);
		$this->call($renderer, 'applyRetentionClocks', entity: $withDate);
		$this->assertSame([['name' => 'archive', 'due' => '2030-01-01']], $withDate->getRetentionClocks());

		$without = $this->entity();
		$this->call($renderer, 'applyRetentionClocks', entity: $without);
		$this->assertNull($without->getRetentionClocks());
	}//end testRetentionClocksAreAttachedWhenTheObjectHasARetentionBasis()

	/**
	 * Without a container, or when the clock service fails, the object has no clocks.
	 *
	 * @return void
	 */
	public function testRetentionClocksAreSkippedWhenTheyCannotBeRead(): void {
		$entity = $this->entity();
		$entity->setProcessingActivityId('pa-1');

		$this->call($this->renderer(), 'applyRetentionClocks', entity: $entity);
		$this->assertNull($entity->getRetentionClocks());

		$failing = $this->renderer(container: $this->container(RetentionClockService::class, new RuntimeException('no clocks')));
		$this->call($failing, 'applyRetentionClocks', entity: $entity);
		$this->assertNull($entity->getRetentionClocks());
		$this->assertSame(['[RenderObject] retention clocks skipped for u-1: no clocks'], $this->logged['debug']);
	}//end testRetentionClocksAreSkippedWhenTheyCannotBeRead()

	// ----------------------------------------------------------- rights

	/**
	 * `@self.can` is asked for in a list or a comma string; other extends do not ask.
	 *
	 * @return void
	 */
	public function testAsksForRights(): void {
		$asks = new ReflectionMethod(RenderObject::class, 'asksForRights');

		$this->assertTrue($asks->invoke(null, ['@self.can']));
		$this->assertTrue($asks->invoke(null, 'owner, @self.can'));
		$this->assertFalse($asks->invoke(null, '@self.canX'));
		$this->assertFalse($asks->invoke(null, ['owner']));
		$this->assertFalse($asks->invoke(null, null));
	}//end testAsksForRights()

	/**
	 * A rights marker that cannot be built is left off, logged at debug.
	 *
	 * @return void
	 */
	public function testARightsMarkerThatCannotBeBuiltIsLeftOff(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no permissions'));
		$renderer = $this->renderer(container: $container);
		$entity = $this->entity();

		$this->call($renderer, 'applyUpdateRightMarker', run: $this->renderRun($entity, new Schema(), extend: '@self.can'));

		$this->assertNull($entity->getCan());
		$this->assertSame(['[RenderObject] update right marker skipped for u-1: no permissions'], $this->logged['debug']);
	}//end testARightsMarkerThatCannotBeBuiltIsLeftOff()

	/**
	 * Without a container, or without the ask, no marker is set and nothing is logged.
	 *
	 * @return void
	 */
	public function testNoRightsMarkerWithoutContainerOrAsk(): void {
		$entity = $this->entity();
		$this->call($this->renderer(), 'applyUpdateRightMarker', run: $this->renderRun($entity, new Schema(), extend: ['@self.can']));
		$this->assertNull($entity->getCan());

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$this->call($this->renderer(container: $container), 'applyUpdateRightMarker', run: $this->renderRun($entity, new Schema(), extend: ['owner']));
		$this->assertNull($entity->getCan());
		$this->assertSame([], $this->logged['debug']);
	}//end testNoRightsMarkerWithoutContainerOrAsk()

	/**
	 * A manage right that cannot be judged is false, logged at debug with the object's UUID.
	 *
	 * @return void
	 */
	public function testAManageRightThatCannotBeJudgedIsFalse(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no session'));
		$renderer = $this->renderer(container: $container);

		$this->assertFalse($this->call($renderer, 'mayManage', entity: $this->entity(), owner: 'alice'));
		$this->assertSame(['[RenderObject] manage right marker false for u-1: no session'], $this->logged['debug']);
	}//end testAManageRightThatCannotBeJudgedIsFalse()
}//end class
