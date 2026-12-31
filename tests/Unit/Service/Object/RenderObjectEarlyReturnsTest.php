<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Object\RenderContext;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Object\RenderReadExtensions;
use OCA\OpenRegister\Service\Object\RenderRun;
use OCA\OpenRegister\Service\Object\RenderRuntime;
use OCA\OpenRegister\Service\Object\RowRedaction;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * RenderObject's guard clauses: the inputs on which a render step does nothing and touches no collaborator.
 *
 * The renderer is built without its constructor, so a guard that failed to return
 * would reach an uninitialised collaborator and throw.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RowRedaction::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RenderObjectEarlyReturnsTest extends TestCase {

	private function renderer(?ContainerInterface $container = null, ?IRequest $request = null): RenderObject {
		$renderer = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
		$runtime = new RenderRuntime(
			logger: $this->createMock(LoggerInterface::class),
			extensions: new RenderReadExtensions(),
			request: $request,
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

	private function call(RenderObject $renderer, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(RenderObject::class, $method))->invoke($renderer, ...$args);
	}

	private function renderRun(array|string|null $extend, array $data): RenderRun {
		$context = new RenderContext(new RenderSelection($extend, [], [], []), new RenderPreloads(null, null, null), new RenderPath(0, []), true);
		$run = new RenderRun(new ObjectEntity(), $context);
		$run->data = $data;

		return $run;
	}

	public function testWriteOnlyPropertiesAreNoneWithoutASchemaId(): void {
		$renderer = $this->renderer();

		$this->assertSame([], $this->call($renderer, 'getWriteOnlyProperties', null));
		$this->assertSame([], $this->call($renderer, 'getWriteOnlyProperties', ''));
	}

	public function testEmptyRowListsAreLeftAlone(): void {
		$renderer = $this->renderer();
		$rows = [];

		$renderer->attachLightweightFilesToRows($rows);
		$renderer->resolveTranslationsForRows($rows);
		$renderer->redactWriteOnlyFromRows($rows);

		$this->assertSame([], $rows);
	}

	public function testReadableFileIdsOfOnlyNullUuidsIsEmpty(): void {
		$this->assertSame([], $this->call($this->renderer(), 'readableFileIdsOf', [null, null]));
	}

	public function testLensIsNotAppliedToARowWithoutASchema(): void {
		$row = new ObjectEntity();
		$row->setObject(['a' => 1]);
		$before = $row->getObject();

		$this->call($this->renderer(), 'applyLensToRow', $row, true);

		$this->assertSame($before, $row->getObject());
		$this->assertSame(1, $row->getObject()['a']);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function foreignRows(): array {
		return [
			'string' => ['a row'],
			'int' => [42],
			'null' => [null],
		];
	}

	#[DataProvider('foreignRows')]
	public function testARowOfAnotherShapeIsNotRedacted(mixed $row): void {
		$this->assertSame($row, $this->call($this->renderer(), 'redactedRow', new RowRedaction(), $row));
	}

	public function testAnArrayRowWithoutASchemaIsNotRedacted(): void {
		$row = ['secret' => 's', '@self' => ['schema' => ['nested']]];

		$this->assertSame($row, $this->call($this->renderer(), 'redactedRow', new RowRedaction(), $row));
	}

	public function testFilesAreWrittenIntoAnArrayRowWithoutSelf(): void {
		$row = ['name' => 'x', '@self' => 'junk'];
		$method = new ReflectionMethod(RenderObject::class, 'writeFilesToRow');
		$method->invokeArgs(null, [&$row, [3, 4]]);

		$this->assertSame(['name' => 'x', '@self' => ['files' => [3, 4]]], $row);
	}

	public function testLinkedEntitiesAreNotEnrichedForAStringExtend(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['a' => 1]);
		$before = $entity->getObject();

		$this->call($this->renderer(), 'enrichLinkedEntities', $entity, 'register');

		$this->assertSame($before, $entity->getObject());
		$this->assertSame(1, $entity->getObject()['a']);
	}

	/**
	 * @return array<string, array{0: array|string|null}>
	 */
	public static function extendsWithoutCalculations(): array {
		return [
			'list' => [['schema', 'register']],
			'null' => [null],
			'string' => ['schema'],
		];
	}

	#[DataProvider('extendsWithoutCalculations')]
	public function testCalculationsAreNotAppliedUnlessRequested(array|string|null $extend): void {
		$answer = $this->call($this->renderer(), 'applyRequestedCalculations', $this->renderRun($extend, ['n' => 2]));

		$this->assertSame(['n' => 2], $answer);
	}

	public function testMarkersAreSkippedForAnEntityWithoutUuid(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$renderer = $this->renderer($container);
		$entity = new ObjectEntity();

		$this->call($renderer, 'applyWatcherMarkers', $entity);
		$this->call($renderer, 'applyReadStateMarkers', $entity);

		$this->assertNull($entity->getUuid());
	}

	/**
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function nonStringMetaFlags(): array {
		return [
			'true' => [true, true],
			'one' => [1, true],
			'false' => [false, false],
			'two' => [2, false],
			'array' => [['1'], false],
		];
	}

	#[DataProvider('nonStringMetaFlags')]
	public function testANonStringTranslationMetaFlagCountsOnlyWhenTrueOrOne(mixed $raw, bool $expected): void {
		$request = $this->createMock(IRequest::class);
		$request->expects($this->once())->method('getParam')->with('_translationMeta', null)->willReturn($raw);

		$this->assertSame($expected, $this->call($this->renderer(null, $request), 'shouldAttachLanguageMeta'));
	}
}
