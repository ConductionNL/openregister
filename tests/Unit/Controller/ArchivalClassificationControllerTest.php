<?php

/**
 * An archivist sets one record's selectielijst category (openregister#2030).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ArchivalClassificationController;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\DestructionListCreator;
use OCA\OpenRegister\Service\Archival\DestructionListRepository;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\DestructionService;
use OCA\OpenRegister\Service\Archival\LegalHoldService;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeService;
use OCA\OpenRegister\Service\Archival\RecordCategoryStores;
use OCA\OpenRegister\Service\Archival\RecordWithSchemaReader;
use OCA\OpenRegister\Service\Archival\RecordCategoryWrite;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Service\RecordUpdate;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ArchivalControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The write goes through the same override property and the same validation a save uses.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ArchivalClassificationController::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\RecordCategoryWrite::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\RecordCategoryAnswer::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\RecordCategoryStores::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\RecordWithSchemaReader::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDecisions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalNomination::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalNominationDesk::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalNominationSubject::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReclassification::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\NominationRecompute::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ClassificationOverride::class)]
#[UsesClass(\OCA\OpenRegister\Service\RecordUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectStateWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionReviewService::class)]
class ArchivalClassificationControllerTest extends TestCase {

	/**
	 * Request params.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = ['classification' => '1.2', 'reason' => 'Selectielijst 2020 row applies'];

	/**
	 * The record.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $object;

	/**
	 * The record's schema.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * Validates and re-derives.
	 *
	 * @var RecordRetentionStampsInterface&MockObject
	 */
	private RecordRetentionStampsInterface $retention;

	/**
	 * Records the act.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface $audit;

	/**
	 * Stores the record.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface $objects;

	/**
	 * Loads the record.
	 *
	 * @var ObjectReaderInterface&MockObject
	 */
	private ObjectReaderInterface $reader;

	/**
	 * Derives a nomination when the category is stored as the assignment.
	 *
	 * @var ArchivalNominationService&MockObject
	 */
	private ArchivalNominationService $nominations;

	/**
	 * Finds and stores the record on the assignment path.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper $records;

	/**
	 * Set up a record whose schema archives and lets a record set its category through `cat`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->object = new ObjectEntity();
		$this->object->setUuid('rec-1');
		$this->object->setSchema('7');
		$this->object->setObject(['title' => 'Kapvergunning', 'cat' => '1.1']);
		$this->object->setRetention(['classification' => '1.1']);

		$this->schema = new Schema();
		$this->schema->setArchive(['enabled' => true, 'classification' => '1.1', 'classificationProperty' => 'cat']);

		$this->retention = $this->createMock(type: RecordRetentionStampsInterface::class);
		$this->audit     = $this->createMock(type: AuditTrailMapperInterface::class);
		$this->objects   = $this->createMock(type: MagicMapperInterface::class);
		$this->reader    = $this->createMock(type: ObjectReaderInterface::class);
		$this->reader->method('find')->willReturn($this->object);
		$this->nominations = $this->createMock(type: ArchivalNominationService::class);
		$this->records     = $this->getMockBuilder(className: MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['find', 'update'])->getMock();
		$this->records->method('find')->willReturn($this->object);
	}//end setUp()

	/**
	 * Build the controller for a caller in the given groups.
	 *
	 * @param bool $archivist Whether the caller is in the archivaris group.
	 * @param bool $admin     Whether the caller is an administrator.
	 *
	 * @return ArchivalClassificationController The controller.
	 */
	private function controller(bool $archivist = true, bool $admin = false): ArchivalClassificationController {
		$request = $this->createMock(type: IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, $default = null) => ($this->params[$key] ?? $default));
		$request->method('getParams')->willReturnCallback(fn () => $this->params);

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('rm');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('isInGroup')->willReturn($archivist);
		$groups->method('isAdmin')->willReturn($admin);

		$schemas = $this->createMock(type: SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($this->schema);

		return new ArchivalClassificationController(
			request: $request,
			categories: new RecordCategoryWrite(
				objects: new RecordCategoryStores(records: new RecordWithSchemaReader(reader: $this->reader, schemaMapper: $schemas), store: $this->objects),
				retention: $this->retention,
				auditMapper: $this->audit,
			),
			session: new ControllerSession(
				userSession: $session,
				groupManager: $groups,
				logger: $this->createMock(type: LoggerInterface::class),
			),
			nominations: $this->nominations,
			mappers: $this->archival(session: $session, groups: $groups)->mappers,
		);
	}//end controller()

	/**
	 * The archival services the assignment path uses, over this test's record and nomination mocks.
	 *
	 * @param IUserSession   $session The caller.
	 * @param IGroupManager  $groups  The caller's groups.
	 *
	 * @return \OCA\OpenRegister\Controller\Support\ArchivalControllerServices The services.
	 */
	private function archival(IUserSession $session, IGroupManager $groups): \OCA\OpenRegister\Controller\Support\ArchivalControllerServices {
		$schemas = $this->getMockBuilder(className: SchemaMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$schemas->method('find')->willReturn($this->schema);

		return ArchivalControllerFactory::args(
			'openregister',
			$this->createMock(type: IRequest::class),
			$this->createMock(type: DestructionService::class),
			$this->createMock(type: LegalHoldService::class),
			$this->records,
			$session,
			$groups,
			$this->createMock(type: LoggerInterface::class),
			$this->createMock(type: DestructionListRepository::class),
			new DestructionReviewService(),
			$this->createMock(type: ReviewOutcomeService::class),
			$this->createMock(type: AuditTrailMapper::class),
			$this->nominations,
			$schemas,
			$this->createMock(type: DestructionListCreator::class)
		)[1];
	}//end archival()

	/**
	 * An archivist's category is written through the override property, re-derived, stored and recorded.
	 *
	 * @return void
	 */
	public function testAnArchivistSetsTheCategoryThroughTheOverrideProperty(): void {
		$this->retention->expects($this->once())->method('applyClassification')->willReturnCallback(
			function (RecordUpdate $update): ObjectEntity {
				$this->assertSame(expected: '1.2', actual: $update->object->getObject()['cat']);
				$this->assertSame(expected: '1.1', actual: $update->previousData['cat']);
				$update->object->setRetention(['classification' => '1.2']);
				return $update->object;
			}
		);
		$this->objects->expects($this->once())->method('update');
		$this->audit->expects($this->once())->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event): AuditTrail {
				$this->assertSame(expected: 'archival.classification_set', actual: $event->action);
				$this->assertSame(expected: ['from' => '1.1', 'to' => '1.2', 'reason' => 'Selectielijst 2020 row applies'], actual: $event->context);
				return new AuditTrail();
			}
		);

		$response = $this->controller()->update(id: 'rec-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: '1.2', actual: $response->getData()['classification']);
	}//end testAnArchivistSetsTheCategoryThroughTheOverrideProperty()

	/**
	 * An administrator may set it too.
	 *
	 * @return void
	 */
	public function testAnAdministratorMaySetIt(): void {
		$this->retention->method('applyClassification')->willReturnCallback(fn (RecordUpdate $update) => $update->object);

		$this->assertSame(expected: 200, actual: $this->controller(archivist: false, admin: true)->update(id: 'rec-1')->getStatus());
	}//end testAnAdministratorMaySetIt()

	/**
	 * Anyone else is refused before the record is read.
	 *
	 * @return void
	 */
	public function testAnyoneElseIsRefused(): void {
		$this->reader->expects($this->never())->method('find');

		$this->assertSame(expected: 403, actual: $this->controller(archivist: false)->update(id: 'rec-1')->getStatus());
	}//end testAnyoneElseIsRefused()

	/**
	 * The act is recorded, so a category and a reason are both required.
	 *
	 * @return void
	 */
	public function testACategoryAndAReasonAreRequired(): void {
		foreach (['classification', 'reason'] as $missing) {
			$this->params = ['classification' => '1.2', 'reason' => 'why', $missing => '  '];
			$this->assertSame(expected: 400, actual: $this->controller()->update(id: 'rec-1')->getStatus(), message: $missing);
		}
	}//end testACategoryAndAReasonAreRequired()

	/**
	 * An unknown record answers 404.
	 *
	 * @return void
	 */
	public function testAnUnknownRecordIs404(): void {
		$this->reader = $this->createMock(type: ObjectReaderInterface::class);
		$this->reader->method('find')->willThrowException(new RuntimeException('none'));
		$this->records = $this->getMockBuilder(className: MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['find', 'update'])->getMock();
		$this->records->method('find')->willThrowException(new RuntimeException('none'));
		$this->nominations->expects($this->never())->method($this->anything());

		$this->assertSame(expected: 404, actual: $this->controller()->update(id: 'nope')->getStatus());
	}//end testAnUnknownRecordIs404()

	/**
	 * A schema that declares no override property stores the category as the record's assignment instead.
	 *
	 * @return void
	 */
	public function testASchemaWithoutAnOverridePropertyStoresTheAssignment(): void {
		$this->schema->setArchive(['enabled' => true, 'classification' => '1.1']);
		$this->retention->expects($this->never())->method('applyClassification');
		$this->nominations->expects($this->once())->method('reclassify')
			->with($this->isInstanceOf(className: NominationRecompute::class), '1.2')
			->willReturn(['status' => 'nominated', 'rule' => 'selectielijst']);
		$this->records->expects($this->once())->method('update')->with($this->object);

		$response = $this->controller()->update(id: 'rec-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(
			expected: ['classification' => '1.2', 'nomination' => ['status' => 'nominated', 'rule' => 'selectielijst']],
			actual: $response->getData()
		);
	}//end testASchemaWithoutAnOverridePropertyStoresTheAssignment()

	/**
	 * A null category on a schema with an override property removes the assignment; the override stays.
	 *
	 * @return void
	 */
	public function testANullCategoryRemovesTheAssignmentAndLeavesTheOverride(): void {
		$this->params = ['classification' => null, 'reason' => 'teruggedraaid'];
		$this->retention->expects($this->never())->method('applyClassification');
		$this->nominations->expects($this->once())->method('reclassify')
			->with($this->isInstanceOf(className: NominationRecompute::class), null)
			->willReturn(['status' => 'nominated']);

		$this->assertSame(expected: 200, actual: $this->controller()->update(id: 'rec-1')->getStatus());
		$this->assertSame(expected: '1.1', actual: $this->object->getObject()['cat']);
	}//end testANullCategoryRemovesTheAssignmentAndLeavesTheOverride()

	/**
	 * A category no selectielijst row answers is refused as the save refuses it, and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnUnknownCategoryIs422AndNothingIsStored(): void {
		$this->retention->method('applyClassification')->willThrowException(new ValidationException(message: 'No selectielijst row for 9.9'));
		$this->objects->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('recordObjectEvent');

		$response = $this->controller()->update(id: 'rec-1');

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(expected: 'No selectielijst row for 9.9', actual: $response->getData()['error']);
	}//end testAnUnknownCategoryIs422AndNothingIsStored()

	/**
	 * A record already nominated keeps its category.
	 *
	 * @return void
	 */
	public function testANominatedRecordIs409(): void {
		$this->retention->method('applyClassification')->willThrowException(new ObjectStateWriteException(message: 'Already nominated'));
		$this->objects->expects($this->never())->method('update');

		$this->assertSame(expected: 409, actual: $this->controller()->update(id: 'rec-1')->getStatus());
	}//end testANominatedRecordIs409()

	/**
	 * A store failure answers 500 and records nothing.
	 *
	 * @return void
	 */
	public function testAStoreFailureIs500(): void {
		$this->retention->method('applyClassification')->willReturnCallback(fn (RecordUpdate $update) => $update->object);
		$this->objects->method('update')->willThrowException(new RuntimeException('db down'));
		$this->audit->expects($this->never())->method('recordObjectEvent');

		$this->assertSame(expected: 500, actual: $this->controller()->update(id: 'rec-1')->getStatus());
	}//end testAStoreFailureIs500()
}//end class
