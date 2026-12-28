<?php

/**
 * LifecycleOffEdgeMove unit tests: the checks, the field-only save inside both marks, the release.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks;
use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMove;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/changes/lifecycle-move-off-the-edges/specs/object-lifecycle/spec.md
 */
class LifecycleOffEdgeMoveTest extends TestCase {

	private const UUID = '00000000-0000-0000-0000-0000000000e1';

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	/** @var SchemaMapper&MockObject */
	private SchemaMapper $schemas;

	private LifecycleActionContext $actions;

	private LifecycleOffEdgeMarks $marks;

	private LifecycleOffEdgeMove $move;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->actions = new LifecycleActionContext();
		$this->marks   = new LifecycleOffEdgeMarks();
		$this->move    = new LifecycleOffEdgeMove(
			services: new TransitionEngineServices(
				subjects: new TransitionSubjects($this->objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $this->schemas, $this->createMock(MagicMapperInterface::class))),
				dispatch: new TransitionDispatch($this->createMock(IEventDispatcher::class), new LifecycleWriteBoundary($this->actions), $this->createMock(LifecycleActionProviderRegistry::class)),
				platform: new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class)),
				permissionHandler: $this->createMock(ObjectAccessInterface::class)
			),
			marks: $this->marks
		);
	}//end setUp()

	/**
	 * An object in state $state of a schema with $annotation (null: no lifecycle).
	 *
	 * @param string     $state      The current state.
	 * @param array|null $annotation The lifecycle block.
	 *
	 * @return void
	 */
	private function givenObject(string $state, ?array $annotation): void {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setRegister('5');
		$object->setSchema('7');
		$object->setObject(['title' => 'Melding', 'status' => $state]);
		$this->objects->method('find')->willReturn($object);

		$schema = new Schema();
		$config = [];
		if ($annotation !== null) {
			$config['x-openregister-lifecycle'] = $annotation;
		}

		$schema->setConfiguration($config);
		$this->schemas->method('find')->willReturn($schema);
	}//end givenObject()

	/**
	 * A static lifecycle: a -> b -> c, initial a.
	 *
	 * @return array<string, mixed>
	 */
	private static function lifecycle(): array {
		return [
			'field' => 'status',
			'initial' => 'a',
			'transitions' => [
				'start' => ['from' => ['a'], 'to' => 'b'],
				'finish' => ['from' => ['b'], 'to' => 'c'],
			],
		];
	}//end lifecycle()

	public function testMovesToAKnownStateNoTransitionReachesSavingOnlyTheField(): void {
		$this->givenObject(state: 'a', annotation: self::lifecycle());
		$seen = [];
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$seen): ObjectEntity {
				$seen = [
					'object' => $object,
					'uuid' => $options->uuid,
					'rbac' => $_rbac,
					'tenancy' => $_multitenancy,
					'offEdge' => $this->marks->markFor(self::UUID),
					'system' => $this->actions->systemAppFor(self::UUID),
				];
				$saved = new ObjectEntity();
				$saved->setUuid(self::UUID);
				$saved->setObject($object);
				return $saved;
			}
		);

		$saved = $this->move->moveOffTheEdges(objectId: self::UUID, toState: 'c', app: 'dossiq', reason: 'stuck case');

		$this->assertSame('c', $saved->getObject()['status']);
		$this->assertSame('c', $seen['object']['status']);
		$this->assertSame('Melding', $seen['object']['title']);
		$this->assertSame(self::UUID, $seen['uuid']);
		$this->assertFalse($seen['rbac']);
		$this->assertFalse($seen['tenancy']);
		$this->assertSame(['app' => 'dossiq', 'reason' => 'stuck case'], $seen['offEdge']);
		$this->assertSame('dossiq', $seen['system']);
		$this->assertNull($this->marks->markFor(self::UUID), 'the off-edge mark is released');
		$this->assertNull($this->actions->systemAppFor(self::UUID), 'the system mark is released');
	}//end testMovesToAKnownStateNoTransitionReachesSavingOnlyTheField()

	public function testAnEdgeStateIsKnownAndStringTypedValuesAreRestoredExceptTheField(): void {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setRegister('5');
		$object->setSchema('7');
		$object->setObject(['status' => 'a', 'code' => 12, 'template' => 'tpl-1']);
		$this->objects->method('find')->willReturn($object);

		$schema = new Schema();
		$schema->setProperties(['status' => ['type' => 'string'], 'code' => ['type' => 'string']]);
		$schema->setConfiguration([
			'x-openregister-lifecycle' => [
				'field' => 'status',
				'initial' => 'a',
				'edges' => ['schema' => 'tpl', 'pin' => 'template', 'list' => 'transitions'],
			],
		]);
		$this->schemas->method('find')->willReturn($schema);

		$template = new ObjectEntity();
		$template->setUuid('tpl-1');
		$template->setObject(['transitions' => [['id' => 'close', 'from' => 'a', 'to' => 'closed']]]);
		$store = $this->createMock(ObjectOperationsInterface::class);
		$store->expects($this->once())->method('findAll')->willReturn([$template]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		$restorer = $this->createMock(StringTypedValuesRestorerInterface::class);
		$restorer->expects($this->once())->method('restoreStringTypedValues')
			->with(['status' => 'closed', 'code' => 12, 'template' => 'tpl-1', 'id' => self::UUID], ['code' => ['type' => 'string']])
			->willReturn(['status' => 'closed', 'code' => '12', 'template' => 'tpl-1', 'id' => self::UUID]);

		$saved = [];
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $data) use (&$saved): ObjectEntity {
				$saved = $data;
				return new ObjectEntity();
			}
		);

		$move = new LifecycleOffEdgeMove(
			services: new TransitionEngineServices(
				subjects: new TransitionSubjects($this->objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $this->schemas, $this->createMock(MagicMapperInterface::class))),
				dispatch: new TransitionDispatch(
					$this->createMock(IEventDispatcher::class),
					new LifecycleWriteBoundary($this->actions),
					$this->createMock(LifecycleActionProviderRegistry::class),
					new LifecycleEdgeResolver(container: $container, list: new LifecycleEdgeList(), logger: $this->createMock(LoggerInterface::class))
				),
				platform: new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class)),
				permissionHandler: $this->createMock(ObjectAccessInterface::class),
				stringTypes: $restorer
			),
			marks: $this->marks
		);

		$move->moveOffTheEdges(objectId: self::UUID, toState: 'closed', app: 'dossiq', reason: 'close by hand');

		$this->assertSame(['status' => 'closed', 'code' => '12', 'template' => 'tpl-1', 'id' => self::UUID], $saved);
	}//end testAnEdgeStateIsKnownAndStringTypedValuesAreRestoredExceptTheField()

	/**
	 * Reproduces the refused Jira import (24 Dec): a stored case of type A, imported as a case of
	 * type B in B's first state. Judged by the stored type, B's state is unknown and the move is
	 * refused; moved with the new case type, B's edges know it, and the case type and the state are
	 * saved together.
	 *
	 * @return void
	 */
	public function testAStateIsJudgedByTheCaseTypeItMovesWith(): void {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setRegister('5');
		$object->setSchema('7');
		$object->setObject(['status' => 'a-first', 'caseType' => 'type-a']);
		$this->objects->method('find')->willReturn($object);

		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-lifecycle' => [
				'field' => 'status',
				'edges' => ['schema' => 'tpl', 'match' => ['caseType' => 'caseType'], 'list' => 'transitions'],
			],
		]);
		$this->schemas->method('find')->willReturn($schema);

		$templateA = new ObjectEntity();
		$templateA->setUuid('tpl-a');
		$templateA->setObject(['caseType' => 'type-a', 'transitions' => json_encode([['id' => 'a1', 'from' => 'a-first', 'to' => 'a-second']])]);
		$templateB = new ObjectEntity();
		$templateB->setUuid('tpl-b');
		$templateB->setObject(['caseType' => 'type-b', 'transitions' => json_encode([['id' => 'b1', 'from' => 'b-first', 'to' => 'b-second']])]);
		$store = $this->createMock(ObjectOperationsInterface::class);
		$store->method('findAll')->willReturn([$templateA, $templateB]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($store);

		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(
			static function (array $data) use (&$saved): ObjectEntity {
				$saved = $data;
				return new ObjectEntity();
			}
		);

		$move = new LifecycleOffEdgeMove(
			services: new TransitionEngineServices(
				subjects: new TransitionSubjects($this->objects, new SchemaCatalog($this->createMock(RegisterMapper::class), $this->schemas, $this->createMock(MagicMapperInterface::class))),
				dispatch: new TransitionDispatch(
					$this->createMock(IEventDispatcher::class),
					new LifecycleWriteBoundary($this->actions),
					$this->createMock(LifecycleActionProviderRegistry::class),
					new LifecycleEdgeResolver(container: $container, list: new LifecycleEdgeList(), logger: $this->createMock(LoggerInterface::class))
				),
				platform: new TransitionPlatform($this->createMock(IUserSession::class), $this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class)),
				permissionHandler: $this->createMock(ObjectAccessInterface::class)
			),
			marks: $this->marks
		);

		try {
			$move->moveOffTheEdges(objectId: self::UUID, toState: 'b-first', app: 'openregister', reason: 'import');
			$this->fail('judged by the stored case type, the new type\'s state is unknown');
		} catch (LifecycleOffEdgeRefusedException $refused) {
			$this->assertStringContainsString('"b-first" is not a state this lifecycle knows', $refused->getMessage());
		}

		$move->moveOffTheEdgesWith(objectId: self::UUID, move: ['toState' => 'b-first', 'app' => 'openregister', 'reason' => 'import', 'with' => ['caseType' => 'type-b']]);

		$this->assertSame('b-first', $saved['status']);
		$this->assertSame('type-b', $saved['caseType'], 'the case type is saved with the state');
	}//end testAStateIsJudgedByTheCaseTypeItMovesWith()

	public function testTheInitialStateAndAStatesBlockAreKnown(): void {
		$annotation           = self::lifecycle();
		$annotation['states'] = ['archived' => ['label' => 'Archived']];
		$this->givenObject(state: 'c', annotation: $annotation);
		$this->objects->expects($this->exactly(2))->method('saveObject')->willReturn(new ObjectEntity());

		$this->move->moveOffTheEdges(objectId: self::UUID, toState: 'a', app: 'dossiq', reason: 'reopen');
		$this->move->moveOffTheEdges(objectId: self::UUID, toState: 'archived', app: 'dossiq', reason: 'archive');
	}//end testTheInitialStateAndAStatesBlockAreKnown()

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function refusals(): array {
		return [
			'unknown state' => ['zzz', 'dossiq', 'why', 'is not a state this lifecycle knows'],
			'current state' => ['a', 'dossiq', 'why', 'already in state "a"'],
			'empty state' => ['', 'dossiq', 'why', 'no state was given'],
			'empty app' => ['c', ' ', 'why', 'must name the app and the reason'],
			'empty reason' => ['c', 'dossiq', '', 'must name the app and the reason'],
		];
	}//end refusals()

	#[DataProvider('refusals')]
	public function testRefusesAndSavesNothing(string $toState, string $app, string $reason, string $message): void {
		$this->givenObject(state: 'a', annotation: self::lifecycle());
		$this->objects->expects($this->never())->method('saveObject');

		try {
			$this->move->moveOffTheEdges(objectId: self::UUID, toState: $toState, app: $app, reason: $reason);
			$this->fail('expected a refusal');
		} catch (LifecycleOffEdgeRefusedException $refusal) {
			$this->assertStringStartsWith('lifecycle-off-edge-refused: ', $refusal->getMessage());
			$this->assertStringContainsString($message, $refusal->reason());
		}

		$this->assertNull($this->marks->markFor(self::UUID));
	}//end testRefusesAndSavesNothing()

	public function testRefusesAnObjectWithoutALifecycle(): void {
		$this->givenObject(state: 'a', annotation: null);
		$this->objects->expects($this->never())->method('saveObject');

		$this->expectException(LifecycleOffEdgeRefusedException::class);
		$this->expectExceptionMessage('declares no lifecycle');
		$this->move->moveOffTheEdges(objectId: self::UUID, toState: 'c', app: 'dossiq', reason: 'why');
	}//end testRefusesAnObjectWithoutALifecycle()

	public function testAMissingObjectIsNotFound(): void {
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(LifecycleSubjectNotFoundException::class);
		$this->move->moveOffTheEdges(objectId: 'nope', toState: 'c', app: 'dossiq', reason: 'why');
	}//end testAMissingObjectIsNotFound()

	public function testARefusedSaveReleasesBothMarks(): void {
		$this->givenObject(state: 'a', annotation: self::lifecycle());
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('validation refused'));

		try {
			$this->move->moveOffTheEdges(objectId: self::UUID, toState: 'c', app: 'dossiq', reason: 'why');
			$this->fail('expected the save refusal');
		} catch (RuntimeException $refused) {
			$this->assertSame('validation refused', $refused->getMessage());
		}

		$this->assertNull($this->marks->markFor(self::UUID));
		$this->assertNull($this->actions->systemAppFor(self::UUID));
	}//end testARefusedSaveReleasesBothMarks()

	public function testTheAuditRowOfAMoveOffTheTransitionsNamesTheAppAndTheReason(): void {
		$this->marks->enter(uuid: self::UUID, app: 'dossiq', reason: 'stuck case');
		try {
			$row = $this->auditMapper()->buildEntry(change: new AuditedChange(old: $this->stateObject('a'), new: $this->stateObject('c')));
		} finally {
			$this->marks->leave(uuid: self::UUID);
		}

		$this->assertSame(['offEdge' => true, 'app' => 'dossiq', 'reason' => 'stuck case'], ($row->getChanged()['offEdge'] ?? null));
	}//end testTheAuditRowOfAMoveOffTheTransitionsNamesTheAppAndTheReason()

	public function testAnOrdinaryAuditRowCarriesNoOffEdgeMark(): void {
		$row = $this->auditMapper()->buildEntry(change: new AuditedChange(old: $this->stateObject('a'), new: $this->stateObject('b')));

		$this->assertArrayNotHasKey('offEdge', $row->getChanged());
	}//end testAnOrdinaryAuditRowCarriesNoOffEdgeMark()

	/**
	 * The object in one state.
	 *
	 * @param string $state The state.
	 *
	 * @return ObjectEntity
	 */
	private function stateObject(string $state): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setRegister('5');
		$object->setSchema('7');
		$object->setObject(['title' => 'Melding', 'status' => $state]);
		return $object;
	}//end stateObject()

	/**
	 * The real audit mapper, whose container resolves the shared marks.
	 *
	 * @return AuditTrailMapper
	 */
	private function auditMapper(): AuditTrailMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $class): object {
				if ($class === \OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface::class) {
					return $this->marks;
				}

				throw new RuntimeException('not registered: '.$class);
			}
		);
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		return new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices($container, $this->createMock(LoggerInterface::class), $this->createMock(IUserSession::class), $request)
		);
	}//end auditMapper()
}//end class
