<?php

/**
 * Golden behaviour of TransitionEngine's private normalisers.
 *
 * Pins the slug fallback and its debug records when both lookups fail, the
 * provider entries that are dropped, and the sibling read (incomplete graph,
 * non-entity rows, order with uuid tiebreak). The option normalisation is
 * pinned in TransitionDeclaredInputsTest.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionMethod;
use ReflectionProperty;
use OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer;
use RuntimeException;
use Stringable;

/**
 * TransitionEngine private helpers, golden.
 *
 * @covers \OCA\OpenRegister\Service\Lifecycle\TransitionEngine
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary
 * @uses \OCA\OpenRegister\Service\Lifecycle\TransitionDispatch
 * @uses \OCA\OpenRegister\Service\Lifecycle\TransitionPlatform
 * @uses \OCA\OpenRegister\Service\Lifecycle\TransitionSubjects
 * @uses \OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer
 * @uses \OCA\OpenRegister\Service\Lifecycle\TransitionEventScope
 * @uses \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates
 * @uses \OCA\OpenRegister\Service\Lifecycle\LifecycleGraphSiblings
 * @uses \OCA\OpenRegister\Service\Lifecycle\GraphReopenRight
 * @uses \OCA\OpenRegister\Service\Lifecycle\TransitionDeclaredInputs
 * @uses \OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef
 */
final class TransitionEngineHelpersGoldenTest extends TestCase {

	/**
	 * A complete graph: sibling schema, parent field, order field and the field the parent is read from.
	 *
	 * @var array<string, string>
	 */
	private const GRAPH = ['schema' => 'step', 'parentField' => 'case', 'orderField' => 'pos', 'parentFrom' => 'case'];

	/**
	 * Every log record, as [level, message, context].
	 *
	 * @var array<int, array{0: mixed, 1: string, 2: array}>
	 */
	private array $records = [];

	/**
	 * Every findAll config the engine asked for.
	 *
	 * @var array<int, array>
	 */
	private array $reads = [];

	/**
	 * An engine with the slug contract on, failing lookups and a sibling read that answers $rows.
	 *
	 * @param array $rows What findAll answers.
	 *
	 * @return TransitionEngine The engine.
	 */
	private function engine(array $rows = []): TransitionEngine {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('yes');
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willThrowException(new RuntimeException('no register'));
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willThrowException(new RuntimeException('no schema'));
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($rows): array {
				$this->reads[] = $config;

				return $rows;
			}
		);
		$logger = new class ($this->records) extends AbstractLogger {
			/**
			 * @param array $records The test's record list.
			 */
			public function __construct(private array &$records) {
			}

			/**
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->records[] = [$level, (string) $message, $context];
			}
		};

		return new TransitionEngine(new \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices(
			new TransitionSubjects($objects, new SchemaCatalog($registers, $schemas, $this->createMock(MagicMapperInterface::class))),
			new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary(new LifecycleActionContext()), $this->createMock(LifecycleActionProviderRegistry::class)),
			new TransitionPlatform($this->createMock(IUserSession::class), $appConfig, $logger),
			$this->createMock(PermissionHandler::class)
		));
	}//end engine()

	/**
	 * Call a private method.
	 *
	 * @param TransitionEngine $engine The engine.
	 * @param string           $method The method.
	 * @param array            $args   Its arguments.
	 *
	 * @return mixed What it answers.
	 */
	private static function call(TransitionEngine $engine, string $method, array $args): mixed {
		return (new ReflectionMethod(TransitionEngine::class, $method))->invoke($engine, ...$args);
	}//end call()

	/**
	 * Read the ordered siblings the engine's graph-mode candidates read.
	 *
	 * @param TransitionEngine     $engine The engine.
	 * @param array<string, mixed> $graph  The graph block.
	 * @param ObjectEntity         $object The transitioning object.
	 *
	 * @return list<ObjectEntity> The siblings.
	 */
	private static function siblings(TransitionEngine $engine, array $graph, ObjectEntity $object): array {
		$candidates = (new ReflectionProperty(TransitionEngine::class, 'graphCandidates'))->getValue($engine);
		$siblings   = (new ReflectionProperty(LifecycleGraphCandidates::class, 'siblings'))->getValue($candidates);

		return $siblings->fetchOrderedSiblings(graph: $graph, object: $object);
	}//end siblings()

	/**
	 * A transitioning object under parent p-1, in no register.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function child(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject(['case' => 'p-1']);

		return $object;
	}//end child()

	/**
	 * An object with a uuid and an order.
	 *
	 * @param string    $uuid  The uuid.
	 * @param int|float $order The order value.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function sibling(string $uuid, int|float $order): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['pos' => $order]);

		return $object;
	}//end sibling()

	/**
	 * Both slug lookups failing keep both ids and leave one debug record each, register first.
	 *
	 * @return void
	 */
	public function testFailingSlugLookupsKeepTheIdsAndLogEach(): void {
		$object = new ObjectEntity();
		$object->setRegister('17');
		$object->setSchema('116');

		$announcer = (new ReflectionProperty(TransitionEngine::class, 'announcer'))->getValue($this->engine());
		$scope = (new ReflectionProperty(TransitionAnnouncer::class, 'scope'))->getValue($announcer)->of($object);

		$this->assertSame(['register' => '17', 'schema' => '116'], ['register' => $scope->register, 'schema' => $scope->schema]);
		$this->assertSame(
			[
				['debug', '[TransitionEngine] Register slug not resolved, keeping the id', ['register' => '17', 'exception' => 'no register']],
				['debug', '[TransitionEngine] Schema slug not resolved, keeping the id', ['schema' => '116', 'exception' => 'no schema']],
			],
			$this->records
		);
	}//end testFailingSlugLookupsKeepTheIdsAndLogEach()

	/**
	 * A provider entry that is no array, or names no action, is dropped.
	 *
	 * @return void
	 */
	public function testProviderEntriesThatAreNoActionAreDropped(): void {
		$published = self::call($this->engine(), 'publishProviderActions', [['junk', ['to' => 'x'], ['action' => 'go', 'to' => 'done']]]);

		$this->assertSame([['action' => 'go', 'to' => 'done', 'requires' => null, 'description' => null, 'inputs' => []]], $published);
	}//end testProviderEntriesThatAreNoActionAreDropped()

	/**
	 * An incomplete graph reads nothing; a complete one reads by schema, parent and order.
	 *
	 * @return void
	 */
	public function testTheSiblingReadNeedsSchemaAndParentField(): void {
		$engine = $this->engine(rows: [self::sibling('b', 1)]);

		$noParentField = ['schema' => 'step', 'orderField' => 'pos', 'parentFrom' => 'case'];
		$noSchema      = ['parentField' => 'case', 'orderField' => 'pos', 'parentFrom' => 'case'];
		$this->assertSame([], self::siblings(engine: $engine, graph: $noParentField, object: self::child()));
		$this->assertSame([], self::siblings(engine: $engine, graph: $noSchema, object: self::child()));
		$this->assertSame([], $this->reads);

		self::siblings(engine: $engine, graph: self::GRAPH, object: self::child());
		$this->assertSame([['filters' => ['schema' => 'step', 'case' => 'p-1'], 'sort' => ['pos' => 'ASC']]], $this->reads);
	}//end testTheSiblingReadNeedsSchemaAndParentField()

	/**
	 * Rows that are no entity are dropped; equal orders fall back to the uuid.
	 *
	 * @return void
	 */
	public function testSiblingsAreEntitiesOrderedWithAUuidTiebreak(): void {
		$engine = $this->engine(rows: [self::sibling('c', 2), ['uuid' => 'array-row'], self::sibling('b', 1), self::sibling('a', 2), 'text-row']);

		$siblings = self::siblings(engine: $engine, graph: self::GRAPH, object: self::child());

		$this->assertSame(['b', 'a', 'c'], array_map(static fn (ObjectEntity $o): ?string => $o->getUuid(), $siblings));
		$this->assertSame([0, 1, 2], array_keys($siblings));
	}//end testSiblingsAreEntitiesOrderedWithAUuidTiebreak()
}//end class
