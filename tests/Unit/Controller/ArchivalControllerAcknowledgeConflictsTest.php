<?php

/**
 * Destroying a record over a link conflict needs an explicit acknowledgement.
 *
 * A destroy answer on an entry with link conflicts, or whose conflicts could
 * not all be established, is refused with 422 listing them, before anything
 * happens to the record. With `acknowledgeConflicts: true` the destroy goes
 * through and the audit entry counts the conflicts it overrode. Any other
 * answer never asks.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ArchivalController;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListCreator;
use OCA\OpenRegister\Service\Archival\DestructionListRepository;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\DestructionService;
use OCA\OpenRegister\Service\Archival\LegalHoldService;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ArchivalControllerFactory;
use OCP\AppFramework\Http;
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
 * The link-conflict acknowledgement on ArchivalController::decideEntry().
 */
#[CoversClass(\OCA\OpenRegister\Controller\ArchivalController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionReviewService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDecisions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalNomination::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewEntry::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DecidedEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ReviewAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ReviewerAnswer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ArchivalControllerAcknowledgeConflictsTest extends TestCase {

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The destruction lists, mocked.
	 *
	 * @var DestructionListRepository&MockObject
	 */
	private DestructionListRepository&MockObject $lists;

	/**
	 * The outcome service, mocked.
	 *
	 * @var ReviewOutcomeService&MockObject
	 */
	private ReviewOutcomeService&MockObject $outcomes;

	/**
	 * The conflict check, mocked.
	 *
	 * @var DestructionListConflictRefresh&MockObject
	 */
	private DestructionListConflictRefresh&MockObject $conflicts;

	/**
	 * The audit trail, mocked.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper&MockObject $audit;

	/**
	 * The controller under test.
	 *
	 * @var ArchivalController
	 */
	private ArchivalController $controller;

	/**
	 * Build the controller with the reviewer `els` signed in and list `dl-1` holding her entry `obj-1`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request   = $this->createMock(IRequest::class);
		$this->lists     = $this->createMock(DestructionListRepository::class);
		$this->outcomes  = $this->createMock(ReviewOutcomeService::class);
		$this->conflicts = $this->createMock(DestructionListConflictRefresh::class);
		$this->audit     = $this->createMock(AuditTrailMapper::class);
		$userSession     = $this->createMock(IUserSession::class);
		$groupManager    = $this->createMock(IGroupManager::class);
		$user            = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('els');
		$userSession->method('getUser')->willReturn($user);
		$groupManager->method('isInGroup')->willReturn(true);
		$groupManager->method('isAdmin')->willReturn(false);

		$list = new ObjectEntity();
		$list->setUuid('dl-1');
		$list->setObject(
			[
				'status'    => 'in_review',
				'objects'   => [['uuid' => 'obj-1', 'title' => 'Bezwaar 2019/114', 'reviewer' => 'els']],
				'decisions' => [],
			]
		);
		$this->lists->method('find')->willReturn($list);

		$this->controller = ArchivalControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(DestructionService::class),
			$this->createMock(LegalHoldService::class),
			$this->createMock(MagicMapper::class),
			$userSession,
			$groupManager,
			$this->createMock(LoggerInterface::class),
			$this->lists,
			new DestructionReviewService(conflicts: $this->conflicts),
			$this->outcomes,
			$this->audit,
			$this->createMock(ArchivalNominationService::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(DestructionListCreator::class)
		);
	}//end setUp()

	/**
	 * Answer with these parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return void
	 */
	private function withParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
	}//end withParams()

	/**
	 * The entry's current conflicts.
	 *
	 * @param list<array<string, mixed>> $conflicts The conflicts.
	 * @param bool                       $truncated Whether they could not all be established.
	 *
	 * @return void
	 */
	private function conflicting(array $conflicts, bool $truncated = false): void {
		$this->conflicts->method('forEntry')->with('obj-1')->willReturn(['conflicts' => $conflicts, 'truncated' => $truncated]);
	}//end conflicting()

	/**
	 * An unacknowledged destroy over conflicts is refused with 422 listing them, and nothing is carried out.
	 *
	 * @return void
	 */
	public function testAnUnacknowledgedDestroyOverConflictsIsRefused(): void {
		$conflicts = [['uuid' => 'zaak-9', 'reason' => 'retained longer']];
		$this->conflicting(conflicts: $conflicts);
		$this->withParams(['answer' => 'destroy', 'reason' => 'Past its date']);
		$this->outcomes->expects($this->never())->method('apply');
		$this->lists->expects($this->never())->method('save');

		$response = $this->controller->decideEntry('dl-1', 'obj-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame($conflicts, $response->getData()['linkConflicts']);
		$this->assertFalse($response->getData()['linkConflictsTruncated']);
		$this->assertStringContainsString('acknowledgeConflicts', $response->getData()['error']);
	}//end testAnUnacknowledgedDestroyOverConflictsIsRefused()

	/**
	 * Conflicts that could not all be established refuse the same way, even with none listed.
	 *
	 * @return void
	 */
	public function testAnIncompleteConflictCheckIsRefusedToo(): void {
		$this->conflicting(conflicts: [], truncated: true);
		$this->withParams(['answer' => 'destroy', 'reason' => 'Past its date']);

		$response = $this->controller->decideEntry('dl-1', 'obj-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame([], $response->getData()['linkConflicts']);
		$this->assertTrue($response->getData()['linkConflictsTruncated']);
	}//end testAnIncompleteConflictCheckIsRefusedToo()

	/**
	 * An acknowledged destroy goes through and the audit entry counts the overridden conflicts.
	 *
	 * @return void
	 */
	public function testAnAcknowledgedDestroyIsRecordedWithTheOverriddenCount(): void {
		$this->conflicting(conflicts: [['uuid' => 'zaak-9'], ['uuid' => 'zaak-10']]);
		$this->withParams(['answer' => 'destroy', 'reason' => 'Past its date, accepted', 'acknowledgeConflicts' => 'true']);
		$recorded = [];
		$this->audit->method('recordObjectEvent')->willReturnCallback(
			static function (ObjectAuditEvent $event) use (&$recorded): AuditTrail {
				$recorded[] = $event->context;
				return new AuditTrail();
			}
		);

		$response = $this->controller->decideEntry('dl-1', 'obj-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('destroy', $response->getData()['decision']['answer']);
		$this->assertSame(2, $recorded[0]['overriddenConflicts']);
	}//end testAnAcknowledgedDestroyIsRecordedWithTheOverriddenCount()

	/**
	 * A transfer never asks for the conflicts.
	 *
	 * @return void
	 */
	public function testATransferNeverChecksConflicts(): void {
		$this->conflicts->expects($this->never())->method('forEntry');
		$this->withParams(['answer' => 'transfer', 'reason' => 'Blijvend bewaren']);
		$this->outcomes->method('apply')->willReturn('transfer-list-7');

		$response = $this->controller->decideEntry('dl-1', 'obj-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testATransferNeverChecksConflicts()
}//end class
