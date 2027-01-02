<?php

/**
 * The per-record classification endpoint (openregister#2030), on a schema
 * that declares no override property, so the category is stored as the
 * record's classification assignment (openregister#18885).
 *
 * PUT /api/archival/objects/{id}/classification: archivists and admins only,
 * a reason is required, the category must be text or null, an unknown record
 * is 404, an unknown category is 422 with nothing written, a schema that does
 * not archive is 409 with nothing written, and a change is persisted and
 * audited with the actor's reason.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archival-classification-one-action/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ArchivalClassificationController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\DestructionListCreator;
use OCA\OpenRegister\Service\Archival\DestructionListRepository;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\DestructionService;
use OCA\OpenRegister\Service\Archival\LegalHoldService;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCA\OpenRegister\Service\Archival\RecordCategoryWrite;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeService;
use OCA\OpenRegister\Tests\Support\AuditTrailEvents;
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

/**
 * Tests for ArchivalClassificationController::update() when the category is stored as the assignment.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ArchivalClassificationController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalNominationDesk::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReclassification::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDecisions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalNomination::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalNominationSubject::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionReviewService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\NominationRecompute::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
class ArchivalClassifyTest extends TestCase {

	private IRequest&MockObject $request;

	private MagicMapper&MockObject $objectMapper;

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	private AuditTrailMapper&MockObject $audit;

	private ArchivalNominationService&MockObject $nominations;

	private SchemaMapper&MockObject $schemaMapper;

	private ArchivalClassificationController $controller;

	/**
	 * The request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->objectMapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['update', 'find'])
			->getMock();
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->audit = $this->createMock(AuditTrailMapper::class);
		$this->nominations = $this->createMock(ArchivalNominationService::class);
		$this->schemaMapper = $this->getMockBuilder(SchemaMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['find'])
			->getMock();

		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, $default = null) => ($this->params[$key] ?? $default)
		);
		$this->request->method('getParams')->willReturnCallback(fn () => $this->params);

		$args = ArchivalControllerFactory::args(
			'openregister',
			$this->request,
			$this->createMock(DestructionService::class),
			$this->createMock(LegalHoldService::class),
			$this->objectMapper,
			$this->userSession,
			$this->groupManager,
			$this->createMock(LoggerInterface::class),
			$this->createMock(DestructionListRepository::class),
			new DestructionReviewService(),
			$this->createMock(ReviewOutcomeService::class),
			$this->audit,
			$this->nominations,
			$this->schemaMapper,
			$this->createMock(DestructionListCreator::class)
		);

		// The schema names no override property, so every write goes to the assignment.
		$categories = $this->createMock(type: RecordCategoryWrite::class);
		$categories->method('allowsOverride')->willReturn(false);
		$categories->expects($this->never())->method('set');

		$this->controller = new ArchivalClassificationController(
			request: $this->request,
			categories: $categories,
			session: $args[1]->session,
			nominations: $args[1]->nomination->nominations,
			mappers: $args[1]->mappers,
		);
	}

	/**
	 * Sign a user in.
	 *
	 * @param string $uid         The user id.
	 * @param bool   $isArchivist Whether the user is in the archivaris group.
	 *
	 * @return void
	 */
	private function signIn(string $uid, bool $isArchivist): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isInGroup')->with($uid, 'archivaris')->willReturn($isArchivist);
		$this->groupManager->method('isAdmin')->with($uid)->willReturn(false);
	}

	/**
	 * A body without a classification key is refused; it does not remove the assignment.
	 *
	 * @return void
	 */
	public function testAMissingClassificationIsRefused(): void {
		$this->signIn('els', true);
		$this->params = ['reason' => 'besluit'];
		$this->nominations->expects($this->never())->method($this->anything());
		$this->objectMapper->expects($this->never())->method('update');

		$this->assertSame(400, $this->controller->update('o-1')->getStatus());
	}//end testAMissingClassificationIsRefused()

	/**
	 * A stored record of schema 5, found by the mapper.
	 *
	 * @return ObjectEntity The record.
	 */
	private function storedRecord(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('5');
		$object->setRetention(['archiefnominatie' => 'vernietigen']);
		$this->objectMapper->method('find')->willReturn($object);
		$this->schemaMapper->method('find')->willReturn(new Schema());

		return $object;
	}

	public function testANonArchivistIsRefusedAndNothingIsWritten(): void {
		$this->signIn('bob', false);
		$this->params = ['classification' => '2.3', 'reason' => 'besluit'];
		$this->nominations->expects($this->never())->method($this->anything());
		$this->audit->expects($this->never())->method($this->anything());

		$this->assertSame(403, $this->controller->update('o-1')->getStatus());
	}

	public function testAnAnonymousCallerIsRefused(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->assertSame(401, $this->controller->update('o-1')->getStatus());
	}

	public function testAReasonIsRequired(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => '2.3', 'reason' => '  '];
		$this->nominations->expects($this->never())->method($this->anything());

		$response = $this->controller->update('o-1');

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('a reason are required', $response->getData()['error']);
	}

	public function testACategoryThatIsNotTextIsRefused(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => ['2.3'], 'reason' => 'besluit'];
		$this->nominations->expects($this->never())->method($this->anything());

		$this->assertSame(400, $this->controller->update('o-1')->getStatus());
	}

	public function testAnUnknownRecordIs404(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => '2.3', 'reason' => 'besluit'];
		$this->objectMapper->method('find')->willThrowException(new \RuntimeException('none'));
		$this->nominations->expects($this->never())->method($this->anything());

		$response = $this->controller->update('o-1');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Record not found'], $response->getData());
	}

	public function testACategoryThatMatchesNoRowIs422AndNothingIsWritten(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => '9.9', 'reason' => 'besluit'];
		$this->storedRecord();
		$this->nominations->method('reclassify')->willThrowException(new ValidationException('The selectielijst category "9.9" matches no selectielijst row.'));
		$this->objectMapper->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('recordObjectEvent');

		$response = $this->controller->update('o-1');

		$this->assertSame(422, $response->getStatus());
		$this->assertStringContainsString('"9.9"', $response->getData()['error']);
	}

	public function testASchemaThatDoesNotArchiveIs409AndTheRecordIsLeftAsItWas(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => '2.3', 'reason' => 'besluit'];
		$object = $this->storedRecord();
		$this->nominations->method('reclassify')->willReturnCallback(
			static function (NominationRecompute $request): array {
				$request->object->setRetention(['classificationAssignment' => ['classification' => '2.3']]);
				return ['status' => 'not_applicable'];
			}
		);
		$this->objectMapper->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('recordObjectEvent');

		$response = $this->controller->update('o-1');
		$this->assertSame(409, $response->getStatus());
		$this->assertSame(
			['error' => 'This schema declares no archiving, so the record has no classification to set'],
			$response->getData()
		);
		$this->assertSame(['archiefnominatie' => 'vernietigen'], $object->getRetention());
	}

	public function testAChangeIsPersistedAndAuditedWithTheActorAndReason(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => ' 2.3 ', 'reason' => 'besluit 12'];
		$object = $this->storedRecord();
		$this->nominations->expects($this->once())->method('reclassify')
			->with(
				$this->callback(static fn (NominationRecompute $request): bool => $request->object === $object && $request->actor === 'els' && $request->reason === 'besluit 12'),
				'2.3'
			)
			->willReturn(['status' => 'nominated', 'rule' => 'selectielijst']);
		$this->objectMapper->expects($this->once())->method('update')->with($object);
		$this->audit->expects($this->once())->method('recordObjectEvent')
			->with(AuditTrailEvents::matching([$object, 'archival.classification_set', ['classification' => '2.3', 'status' => 'nominated', 'rule' => 'selectielijst', 'reason' => 'besluit 12']]));

		$response = $this->controller->update('o-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['classification' => '2.3', 'nomination' => ['status' => 'nominated', 'rule' => 'selectielijst']], $response->getData());
	}

	public function testANullCategoryRemovesTheAssignment(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => null, 'reason' => 'teruggedraaid'];
		$this->storedRecord();
		$this->nominations->expects($this->once())->method('reclassify')
			->with($this->isInstanceOf(NominationRecompute::class), null)
			->willReturn(['status' => 'nominated']);

		$this->assertSame(200, $this->controller->update('o-1')->getStatus());
	}

	public function testAFailedSaveIs500AndRecordsNothing(): void {
		$this->signIn('els', true);
		$this->params = ['classification' => '2.3', 'reason' => 'besluit'];
		$this->storedRecord();
		$this->nominations->method('reclassify')->willReturn(['status' => 'nominated']);
		$this->objectMapper->expects($this->once())->method('update')->willThrowException(new \RuntimeException('disk full'));
		$this->audit->expects($this->never())->method('recordObjectEvent');

		$response = $this->controller->update('o-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The classification could not be changed'], $response->getData());
	}
}
