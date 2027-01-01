<?php

/**
 * OpenRegister TransitionEngine: subjects without a schema or annotation, and empty graphs
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEngine::class)]
#[UsesClass(\OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\GraphMoveCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionAnnouncer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEventScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionCommand::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\GraphSiblingRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionListing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionWords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleCallerPermission::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleProviderMove::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleStaticMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionApplier::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionBoundary::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionEngineParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSave::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubjectLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSystemRun::class)]
class TransitionEngineSubjectGapsTest extends TestCase {
	private const PARENT = '00000000-0000-0000-0000-000000000000';

	private const S1 = '00000000-0000-0000-0000-000000000001';

	private const S2 = '00000000-0000-0000-0000-000000000002';

	private const S3 = '00000000-0000-0000-0000-000000000003';

	private const CASE = '00000000-0000-0000-0000-0000000000aa';

	private ObjectService&MockObject $objectService;

	private SchemaMapper&MockObject $schemaMapper;

	private TransitionEngine $engine;

	/**
	 * Build the engine; the caller holds every permission.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$permission = $this->createMock(PermissionHandler::class);
		$permission->method('hasPermission')->willReturnCallback(static fn (PermissionAsk $ask): bool => true);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		$this->engine = new TransitionEngine(new \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices(
			new \OCA\OpenRegister\Service\Lifecycle\TransitionSubjects(
				$this->objectService,
				new \OCA\OpenRegister\Db\SchemaCatalog(
					$this->createMock(RegisterMapper::class),
					$this->schemaMapper,
					$this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)
				)
			),
			new \OCA\OpenRegister\Service\Lifecycle\TransitionDispatch(
				$this->createMock(IEventDispatcher::class),
				new \OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary(new \OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext()),
				$this->createMock(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry::class)
			),
			new \OCA\OpenRegister\Service\Lifecycle\TransitionPlatform($this->createMock(IUserSession::class), $appConfig, $this->createMock(LoggerInterface::class)),
			$permission
		));
	}//end setUp()

	/**
	 * The case object, with a schema reference.
	 *
	 * @param string|null $schemaRef The schema reference
	 * @param string      $status    The current status
	 *
	 * @return ObjectEntity The case.
	 */
	private function caseObject(?string $schemaRef, string $status = self::S2): ObjectEntity {
		$case = new ObjectEntity();
		$case->setUuid(self::CASE);
		$case->setSchema($schemaRef);
		$case->setRegister('1');
		$case->setObject(['caseType' => self::PARENT, 'status' => $status]);
		return $case;
	}//end caseObject()

	/**
	 * A schema carrying the given configuration.
	 *
	 * @param array<string, mixed> $configuration The schema configuration
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $configuration): Schema {
		$schema = new Schema();
		$schema->setSlug('case');
		$schema->setConfiguration($configuration);
		return $schema;
	}//end schema()

	/**
	 * A graph annotation with the given extras.
	 *
	 * @param array<string, mixed> $extras Keys added to the graph block
	 *
	 * @return array<string, mixed> The schema configuration.
	 */
	private static function graph(array $extras): array {
		return [
			'x-openregister-lifecycle' => [
				'field' => 'status',
				'graph' => array_merge(
					[
						'schema' => 'statustype',
						'parentField' => 'caseType',
						'parentFrom' => 'caseType',
						'orderField' => 'order',
						'finalField' => 'isFinal',
						'allowedMoves' => 'forward',
					],
					$extras
				),
			],
		];
	}//end graph()

	/**
	 * A statusType sibling.
	 *
	 * @param string $uuid  The uuid
	 * @param string $name  The name
	 * @param int    $order The order
	 * @param bool   $final Whether it is terminal
	 *
	 * @return ObjectEntity The sibling.
	 */
	private function statusType(string $uuid, string $name, int $order, bool $final): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setName($name);
		$entity->setObject(['name' => $name, 'caseType' => self::PARENT, 'order' => $order, 'isFinal' => $final]);
		return $entity;
	}//end statusType()

	/**
	 * The three statuses, the last terminal.
	 *
	 * @return list<ObjectEntity>
	 */
	private function siblings(): array {
		return [
			$this->statusType(self::S1, 'Ontvangen', 1, false),
			$this->statusType(self::S2, 'In behandeling', 2, false),
			$this->statusType(self::S3, 'Afgehandeld', 3, true),
		];
	}//end siblings()

	/**
	 * An object that the read answers as null is reported not found.
	 *
	 * @return void
	 */
	public function testAnObjectReadAsNullIsNotFound(): void {
		$this->objectService->method('find')->willReturn(null);

		$this->expectException(LifecycleSubjectNotFoundException::class);
		$this->expectExceptionMessage('Object "' . self::CASE . '" not found.');
		$this->engine->availableActions(self::CASE);
	}//end testAnObjectReadAsNullIsNotFound()

	/**
	 * An object without a schema reference offers no actions and cannot transition.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaOffersNothingAndCannotTransition(): void {
		$this->objectService->method('find')->willReturn($this->caseObject(null));
		$this->schemaMapper->expects($this->never())->method('find');

		$this->assertSame([], $this->engine->availableActions(self::CASE));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Object schema could not be resolved.');
		$this->engine->transition(self::CASE, 'move-to-' . self::S3);
	}//end testAnObjectWithoutASchemaOffersNothingAndCannotTransition()

	/**
	 * A schema that cannot be loaded is treated as no schema.
	 *
	 * @return void
	 */
	public function testAnUnloadableSchemaOffersNothing(): void {
		$this->objectService->method('find')->willReturn($this->caseObject('case'));
		$this->schemaMapper->expects($this->once())->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertSame([], $this->engine->availableActions(self::CASE));
	}//end testAnUnloadableSchemaOffersNothing()

	/**
	 * A schema without a lifecycle annotation offers nothing and refuses a transition naming the schema.
	 *
	 * @return void
	 */
	public function testASchemaWithoutALifecycleOffersNothingAndRefusesATransition(): void {
		$this->objectService->method('find')->willReturn($this->caseObject('case'));
		$this->schemaMapper->method('find')->willReturn($this->schema([]));

		$this->assertSame([], $this->engine->availableActions(self::CASE));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Schema "case" does not declare x-openregister-lifecycle.');
		$this->engine->transition(self::CASE, 'move-to-' . self::S3);
	}//end testASchemaWithoutALifecycleOffersNothingAndRefusesATransition()

	/**
	 * A graph whose sibling read finds nothing offers nothing.
	 *
	 * @return void
	 */
	public function testAGraphWithoutSiblingsOffersNothing(): void {
		$this->objectService->method('find')->willReturn($this->caseObject('case'));
		$this->schemaMapper->method('find')->willReturn($this->schema(self::graph([])));
		$this->objectService->expects($this->atLeastOnce())->method('findAll')->willReturn([]);

		$this->assertSame([], $this->engine->availableActions(self::CASE));
	}//end testAGraphWithoutSiblingsOffersNothing()

	/**
	 * An unknown allowedMoves value offers no ordered move.
	 *
	 * @return void
	 */
	public function testAnUnknownAllowedMovesValueOffersNothing(): void {
		$this->objectService->method('find')->willReturn($this->caseObject('case'));
		$this->schemaMapper->method('find')->willReturn($this->schema(self::graph(['allowedMoves' => 'sideways'])));
		$this->objectService->method('findAll')->willReturn($this->siblings());

		$this->assertSame([], $this->engine->availableActions(self::CASE));
	}//end testAnUnknownAllowedMovesValueOffersNothing()

	/**
	 * A reopen whose target matches no sibling leaves a terminal case locked.
	 *
	 * @return void
	 */
	public function testAReopenToAMissingTargetOffersNothing(): void {
		$this->objectService->method('find')->willReturn($this->caseObject('case', self::S3));
		$this->schemaMapper->method('find')->willReturn($this->schema(self::graph(['reopen' => ['to' => ['name' => 'Nowhere']]])));
		$this->objectService->method('findAll')->willReturn($this->siblings());

		$this->assertSame([], $this->engine->availableActions(self::CASE));
	}//end testAReopenToAMissingTargetOffersNothing()
}//end class
