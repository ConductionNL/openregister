<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ExtendDotRun;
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

/**
 * The helpers RenderObject's oversized units were split into keep the behaviour of the code they came from.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendDotRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RenderObjectUnitSizeHelpersTest extends TestCase {

	private function renderer(?ContainerInterface $container = null): RenderObject {
		$renderer = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
		$runtime = new RenderRuntime(
			logger: $this->createMock(LoggerInterface::class),
			extensions: new RenderReadExtensions(),
			request: null,
			container: $container
		);
		\Closure::bind(
			function (RenderRuntime $runtime): void {
				$this->runtime = $runtime;
			},
			$renderer,
			RenderObject::class
		)($runtime);

		return $renderer;
	}

	private function call(?RenderObject $renderer, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(RenderObject::class, $method))->invoke($renderer, ...$args);
	}

	public function testExtendShorthandsBecomeTheirSelfExtends(): void {
		$extend = $this->call(null, 'normalizeExtend', ['_schema', 'owner', '_register', '_files'], []);

		$this->assertSame(['@self.schema', 'owner', '@self.register', '@self.files'], $extend);
	}

	public function testExtendWithoutDropsThePropertyAndItsDottedExtendsOnly(): void {
		$extend = $this->call(null, 'extendWithout', ['source', 'source.owner', 'sourceTwo', 'other.source'], 'source');

		$this->assertSame(['sourceTwo', 'other.source'], $extend);
	}

	public function testSubExtendIsLedByAllOnlyWhenTheRunCarriesIt(): void {
		$run = new ExtendDotRun();
		$run->keyExtends = ['owner'];
		$this->assertSame(['owner'], $this->call(null, 'subExtendOf', $run));

		$run->allFlag = true;
		$this->assertSame(['all', 'owner'], $this->call(null, 'subExtendOf', $run));
	}

	public function testLinkedValuesSkipNullAndUseTheSetterOfTheExtend(): void {
		$entity = new ObjectEntity();
		$entity->setNotes(['kept']);

		$this->call(null, 'setLinkedValues', $entity, ['_notes' => null]);
		$this->assertSame(['kept'], $entity->getNotes());

		$this->call(null, 'setLinkedValues', $entity, ['_notes' => [['id' => 1]]]);
		$this->assertSame([['id' => 1]], $entity->getNotes());
	}

	public function testMarkerUuidIsNullWithoutAContainerOrAUuid(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('abc-123');
		$this->assertNull($this->call($this->renderer(), 'markerUuid', $entity));

		$withContainer = $this->renderer(container: $this->createMock(ContainerInterface::class));
		$this->assertSame('abc-123', $this->call($withContainer, 'markerUuid', $entity));
		$this->assertNull($this->call($withContainer, 'markerUuid', new ObjectEntity()));
	}
}
