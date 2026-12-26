<?php

/**
 * Tests for FlowPortability: export, the import preview, matching and the draft-version outcome.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowIdentity;
use OCA\OpenRegister\Service\Flow\FlowImportDrafts;
use OCA\OpenRegister\Service\Flow\FlowImportMatcher;
use OCA\OpenRegister\Service\Flow\FlowPortability;
use OCA\OpenRegister\Service\Flow\FlowReferences;
use OCA\OpenRegister\Service\Flow\FlowPortableDocument;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Portable flows through the flow service, with synthetic flows only.
 */
class FlowPortabilityTest extends TestCase {

	private const UUID = '0f8fad5b-d9cb-469f-a165-70867728950e';
	private const OTHER_UUID = '7c9e6679-7425-40de-944b-e07fc1f90ae7';
	private const TOKEN = '0123456789abcdef0123456789abcdef';

	/**
	 * The flow service mock.
	 *
	 * @var FlowService&MockObject
	 */
	private FlowService&MockObject $flows;

	/**
	 * The version service mock.
	 *
	 * @var FlowVersionServiceInterface&MockObject
	 */
	private FlowVersionServiceInterface&MockObject $versions;

	/**
	 * The mapper mock.
	 *
	 * @var FlowMapperInterface&MockObject
	 */
	private FlowMapperInterface&MockObject $mapper;

	/**
	 * Flows on this instance by uuid, any organisation.
	 *
	 * @var array<string, Flow>
	 */
	private array $instance = [];

	/**
	 * The uuids the caller may see.
	 *
	 * @var list<string>
	 */
	private array $visible = [];

	/**
	 * Wire the mocks to the in-memory instance.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->flows = $this->createMock(FlowService::class);
		$this->versions = $this->createMock(FlowVersionServiceInterface::class);
		$this->mapper = $this->createMock(FlowMapperInterface::class);

		$this->flows->method('activeOrganisation')->willReturn('org-1');
		$this->flows->method('find')->willReturnCallback(function (string $uuid): Flow {
			if (in_array($uuid, $this->visible, true) === false) {
				throw new DoesNotExistException('No such flow');
			}

			return $this->instance[$uuid];
		});
		$this->mapper->method('findByUuid')->willReturnCallback(function (string $uuid): Flow {
			if (isset($this->instance[$uuid]) === false) {
				throw new DoesNotExistException('none');
			}

			return $this->instance[$uuid];
		});
		$this->mapper->method('findAllFlows')->willReturnCallback(function (FlowSelection $selection): array {
			return array_values(array_filter(
				$this->instance,
				static fn (Flow $flow): bool => $flow->getOrganisation() === $selection->organisation
					&& $flow->getApp() === $selection->app
					&& $flow->getSlug() === $selection->slug
			));
		});
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return FlowPortability
	 */
	private function portability(?IDBConnection $db=null): FlowPortability {
		return new FlowPortability(
			flows: $this->flows,
			drafts: new FlowImportDrafts(versions: $this->versions, db: ($db ?? $this->createMock(originalClassName: IDBConnection::class))),
			matcher: new FlowImportMatcher(flows: $this->flows, identity: new FlowIdentity(mapper: $this->mapper)),
			logger: new NullLogger(),
			references: new FlowReferences(mapper: $this->mapper)
		);
	}//end portability()

	/**
	 * A stored flow, added to the instance.
	 *
	 * @param string $uuid      The uuid.
	 * @param string $status    The lifecycle status of the head.
	 * @param bool   $visible   Whether the caller sees it.
	 * @param string $org       Its organisation.
	 *
	 * @return Flow
	 */
	private function stored(string $uuid=self::UUID, string $status=FlowVersion::STATUS_PUBLISHED, bool $visible=true, string $org='org-1'): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setName('Sync issues');
		$flow->setSlug('sync-issues');
		$flow->setApp('integriq');
		$flow->setOwner('admin');
		$flow->setOrganisation($org);
		$flow->setConfiguration('tracker');
		$flow->setEnabled(true);
		$flow->setVersion(3);
		$flow->setLifecycleStatus($status);
		$flow->setNodes([
			['id' => 'hook', 'type' => TriggerWebhookNode::TYPE, 'config' => ['token' => self::TOKEN]],
			['id' => 'map', 'type' => 'mapping', 'config' => ['mapping' => 'issue']],
		]);
		$flow->setEdges([['from' => 'hook', 'to' => 'map']]);
		$this->instance[$uuid] = $flow;
		if ($visible === true) {
			$this->visible[] = $uuid;
		}

		return $flow;
	}//end stored()

	/**
	 * The portable form of the stored flow, as another instance exported it.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array<string, mixed>
	 */
	private static function exported(Flow $flow): array {
		return FlowPortableDocument::fromFlow(flow: $flow);
	}//end exported()

	/**
	 * An export leaves owner, organisation, id and webhook tokens out and keeps the identity.
	 *
	 * @return void
	 */
	public function testExportCarriesIdentityAndLeavesInstanceValuesOut(): void {
		$this->stored();
		$document = $this->portability()->export(uuids: [self::UUID]);

		$this->assertSame(FlowPortableDocument::TYPE, $document['type']);
		$flow = $document['flows'][0];
		$this->assertSame(self::UUID, $flow['uuid']);
		$this->assertSame('sync-issues', $flow['slug']);
		$this->assertSame('integriq', $flow['app']);
		$this->assertSame('tracker', $flow['configuration']);
		$this->assertArrayNotHasKey('owner', $flow);
		$this->assertArrayNotHasKey('organisation', $flow);
		$this->assertArrayNotHasKey('id', $flow);
		$this->assertArrayNotHasKey('token', $flow['nodes'][0]['config']);
		$this->assertSame(3, $flow['sourceVersion']['version']);
	}//end testExportCarriesIdentityAndLeavesInstanceValuesOut()

	/**
	 * An export by configuration lists the configuration's flows.
	 *
	 * @return void
	 */
	public function testExportByConfiguration(): void {
		$flow = $this->stored();
		$this->flows->expects($this->once())->method('listFlows')->willReturnCallback(
			function ($query) use ($flow): array {
				$this->assertSame('tracker', $query->filters['configuration']);
				return [$flow];
			}
		);

		$document = $this->portability()->export(uuids: [], configuration: 'tracker');

		$this->assertCount(1, $document['flows']);
	}//end testExportByConfiguration()

	/**
	 * Naming nothing to export is refused.
	 *
	 * @return void
	 */
	public function testExportOfNothingIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->portability()->export(uuids: []);
	}//end testExportOfNothingIsRefused()

	/**
	 * An unknown flow is created and keeps its exported uuid when that is free.
	 *
	 * @return void
	 */
	public function testPreviewOfAnUnknownFlowIsACreateKeepingItsUuid(): void {
		$entry = self::exported($this->stored());
		$this->instance = [];
		$this->visible = [];

		$report = $this->portability()->preview(document: ['flows' => [$entry]]);

		$this->assertSame(FlowPortability::ACTION_CREATE, $report['flows'][0]['action']);
		$this->assertSame(self::UUID, $report['flows'][0]['uuid']);
		$this->assertSame(FlowPortability::DRAFT_NEW, $report['flows'][0]['draft']);
		$this->assertSame(1, $report['summary']['create']);
	}//end testPreviewOfAnUnknownFlowIsACreateKeepingItsUuid()

	/**
	 * In another organisation of the same instance the uuid is taken, so the flow is created under a new one.
	 *
	 * @return void
	 */
	public function testImportIntoAnotherOrganisationCreatesUnderANewUuid(): void {
		$entry = self::exported($this->stored(visible: false, org: 'org-2'));
		$this->flows->expects($this->once())->method('save')->willReturnCallback(
			function (array $data, ?string $uuid=null): Flow {
				$this->assertNull($uuid);
				$this->assertArrayNotHasKey('uuid', $data);
				$this->assertFalse($data['enabled'], 'a new flow arrives disabled');
				$this->assertSame('sync-issues', $data['slug']);
				$this->assertSame('tracker', $data['configuration']);
				$this->assertArrayNotHasKey('owner', $data, 'the importing administrator owns it, not the exporter');
				$this->assertArrayNotHasKey('organisation', $data, 'the active organisation of the importer holds it');
				$created = new Flow();
				$created->setUuid(self::OTHER_UUID);
				$created->setSlug('sync-issues');
				$created->setVersion(1);
				$created->setLifecycleStatus(FlowVersion::STATUS_DRAFT);
				return $created;
			}
		);

		$report = $this->portability()->import(document: [$entry]);

		$this->assertSame(FlowPortability::ACTION_CREATE, $report['flows'][0]['action']);
		$this->assertSame(self::OTHER_UUID, $report['flows'][0]['uuid']);
		$this->assertSame(FlowVersion::STATUS_DRAFT, $report['flows'][0]['lifecycleStatus']);
	}//end testImportIntoAnotherOrganisationCreatesUnderANewUuid()

	/**
	 * A preview of a document with two new flows counts two creates and stores nothing.
	 *
	 * @return void
	 */
	public function testPreviewWritesNothing(): void {
		$first = self::exported($this->stored());
		$second = self::exported($this->stored(uuid: self::OTHER_UUID));
		$second['slug'] = 'sync-pulls';
		$this->instance = [];
		$this->visible = [];
		$this->flows->expects($this->never())->method('save');
		$this->versions->expects($this->never())->method('createDraft');
		$this->versions->expects($this->never())->method('publish');

		$report = $this->portability()->preview(document: ['flows' => [$first, $second]]);

		$this->assertSame(2, $report['summary']['create']);
		$this->assertSame(
			[FlowPortability::ACTION_CREATE, FlowPortability::ACTION_CREATE],
			array_column($report['flows'], 'action')
		);
		$this->assertSame([], $this->instance, 'no flow is stored');
	}//end testPreviewWritesNothing()

	/**
	 * Previewing an already imported document again reports every flow unchanged, matched by uuid or slug.
	 *
	 * @return void
	 */
	public function testASecondPreviewIsUnchanged(): void {
		$byUuid = self::exported($this->stored());
		$bySlug = self::exported($this->stored(uuid: self::OTHER_UUID));
		$bySlug['slug'] = 'sync-pulls';
		$this->instance[self::OTHER_UUID]->setSlug('sync-pulls');
		$bySlug['uuid'] = '11111111-2222-4333-8444-555555555555';
		$this->flows->expects($this->never())->method('save');

		$report = $this->portability()->preview(document: ['flows' => [$byUuid, $bySlug]]);

		$this->assertSame(
			[FlowPortability::ACTION_UNCHANGED, FlowPortability::ACTION_UNCHANGED],
			array_column($report['flows'], 'action')
		);
		$this->assertSame(['uuid', 'slug'], array_column($report['flows'], 'matchedBy'));
	}//end testASecondPreviewIsUnchanged()

	/**
	 * The same flow, unchanged, is matched by uuid and left alone.
	 *
	 * @return void
	 */
	public function testUnchangedFlowIsMatchedByUuidAndNotWritten(): void {
		$entry = self::exported($this->stored());
		$this->flows->expects($this->never())->method('save');

		$report = $this->portability()->import(document: ['flows' => [$entry]]);

		$this->assertSame(FlowPortability::ACTION_UNCHANGED, $report['flows'][0]['action']);
		$this->assertSame('uuid', $report['flows'][0]['matchedBy']);
		$this->assertFalse($report['flows'][0]['needsPublish']);
	}//end testUnchangedFlowIsMatchedByUuidAndNotWritten()

	/**
	 * A flow whose uuid differs is matched by app and slug.
	 *
	 * @return void
	 */
	public function testFlowIsMatchedBySlugWhenTheUuidIsUnknown(): void {
		$entry = self::exported($this->stored());
		$entry['uuid'] = self::OTHER_UUID;

		$report = $this->portability()->preview(document: [$entry]);

		$this->assertSame('slug', $report['flows'][0]['matchedBy']);
		$this->assertSame(self::UUID, $report['flows'][0]['uuid']);
		$this->assertSame(FlowPortability::ACTION_UNCHANGED, $report['flows'][0]['action']);
	}//end testFlowIsMatchedBySlugWhenTheUuidIsUnknown()

	/**
	 * A slug held by a flow of the organisation the caller cannot see is reported, not overwritten.
	 *
	 * @return void
	 */
	public function testSlugOfAnInvisibleFlowFails(): void {
		$entry = self::exported($this->stored(visible: false));
		$entry['uuid'] = self::OTHER_UUID;

		$report = $this->portability()->preview(document: [$entry]);

		$this->assertSame(FlowPortability::ACTION_FAILED, $report['flows'][0]['action']);
		$this->assertStringContainsString('cannot see', (string)$report['flows'][0]['message']);
	}//end testSlugOfAnInvisibleFlowFails()

	/**
	 * A changed graph on a published flow becomes a new draft version; nothing is published.
	 *
	 * @return void
	 */
	public function testChangedGraphOnAPublishedFlowOpensANewDraft(): void {
		$stored = $this->stored();
		$entry = self::exported($stored);
		$entry['nodes'][1]['config']['mapping'] = 'issue-v2';
		$draftOf3 = new FlowVersion();
		$draftOf3->setVersion(4);
		$this->versions->method('versionsOf')->willReturn([$draftOf3]);

		$preview = $this->portability()->preview(document: [$entry]);
		$this->assertSame(FlowPortability::ACTION_UPDATE, $preview['flows'][0]['action']);
		$this->assertSame(FlowPortability::DRAFT_NEW, $preview['flows'][0]['draft']);
		$this->assertSame(5, $preview['flows'][0]['draftVersion']);
		$this->assertTrue($preview['flows'][0]['needsPublish']);
		$this->assertSame(['graph'], $preview['flows'][0]['changes']);

		$this->versions->expects($this->once())->method('createDraft')->with($stored);
		$this->versions->expects($this->never())->method('publish');
		$this->flows->expects($this->once())->method('save')->willReturnCallback(
			function (array $data, ?string $uuid=null) use ($stored): Flow {
				$this->assertSame(self::UUID, $uuid);
				$this->assertArrayNotHasKey('enabled', $data, 'an existing flow keeps its enabled state');
				$this->assertSame(self::TOKEN, $data['nodes'][0]['config']['token'], 'the webhook keeps its address');
				$stored->setLifecycleStatus(FlowVersion::STATUS_DRAFT);
				$stored->setVersion(5);
				return $stored;
			}
		);

		$report = $this->portability()->import(document: [$entry]);

		$this->assertSame(FlowVersion::STATUS_DRAFT, $report['flows'][0]['lifecycleStatus']);
		$this->assertSame(5, $report['flows'][0]['draftVersion']);
		$this->assertSame(1, $report['summary']['needsPublish']);
	}//end testChangedGraphOnAPublishedFlowOpensANewDraft()

	/**
	 * A refused save after the new draft was opened rolls that draft back; the flow is reported failed.
	 *
	 * @return void
	 */
	public function testARefusedSaveRollsItsNewDraftBack(): void {
		$stored = $this->stored();
		$entry = self::exported(flow: $stored);
		$entry['nodes'][1]['config']['mapping'] = 'issue-v2';
		$this->versions->method('versionsOf')->willReturn([]);
		$this->versions->expects($this->once())->method('createDraft')->with($stored);
		$this->flows->method('save')->willThrowException(new RuntimeException('runAs is required'));
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');

		$report = $this->portability(db: $db)->import(document: [$entry]);

		$this->assertSame(expected: FlowPortability::ACTION_FAILED, actual: $report['flows'][0]['action']);
		$this->assertSame(expected: 'runAs is required', actual: $report['flows'][0]['message']);
		$this->assertSame(expected: 1, actual: $report['summary'][FlowPortability::ACTION_FAILED]);
	}//end testARefusedSaveRollsItsNewDraftBack()

	/**
	 * One flow's refused save fails that flow alone: its draft is rolled back and the package's other flows still import.
	 *
	 * @spec openspec/changes/flow-import-hygiene/specs/flow-import-hygiene/spec.md#scenario-a-refused-save-rolls-its-new-draft-back
	 *
	 * @return void
	 */
	public function testARefusedSaveFailsOnlyThatFlowAndTheRestStillImport(): void {
		$first = $this->stored();
		$second = $this->stored(uuid: '22222222-2222-4222-8222-222222222222');
		$entryFirst = self::exported(flow: $first);
		$entryFirst['nodes'][1]['config']['mapping'] = 'issue-v2';
		$entrySecond = self::exported(flow: $second);
		$entrySecond['nodes'][1]['config']['mapping'] = 'issue-v2';
		$this->versions->method('versionsOf')->willReturn([]);
		$this->versions->expects($this->exactly(2))->method('createDraft');
		$calls = 0;
		$this->flows->method('save')->willReturnCallback(
			static function (array $data, ?string $uuid=null) use (&$calls, $second): Flow {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('runAs is required');
				}

				return $second;
			}
		);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->exactly(2))->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->once())->method('rollBack');

		$report = $this->portability(db: $db)->import(document: [$entryFirst, $entrySecond]);

		$this->assertSame(expected: FlowPortability::ACTION_FAILED, actual: $report['flows'][0]['action']);
		$this->assertSame(expected: 'runAs is required', actual: $report['flows'][0]['message']);
		$this->assertSame(expected: FlowPortability::ACTION_UPDATE, actual: $report['flows'][1]['action']);
		$this->assertSame(expected: 1, actual: $report['summary'][FlowPortability::ACTION_FAILED]);
		$this->assertSame(expected: 1, actual: $report['summary'][FlowPortability::ACTION_UPDATE]);
	}//end testARefusedSaveFailsOnlyThatFlowAndTheRestStillImport()

	/**
	 * A new draft and its graph write commit together.
	 *
	 * @return void
	 */
	public function testANewDraftAndItsGraphCommitTogether(): void {
		$stored = $this->stored();
		$entry = self::exported(flow: $stored);
		$entry['nodes'][1]['config']['mapping'] = 'issue-v2';
		$this->versions->method('versionsOf')->willReturn([]);
		$this->flows->method('save')->willReturn($stored);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('commit');
		$db->expects($this->never())->method('rollBack');

		$report = $this->portability(db: $db)->import(document: [$entry]);

		$this->assertSame(expected: FlowPortability::ACTION_UPDATE, actual: $report['flows'][0]['action']);
	}//end testANewDraftAndItsGraphCommitTogether()

	/**
	 * A changed graph on a flow already on a draft edits that draft.
	 *
	 * @return void
	 */
	public function testChangedGraphOnADraftEditsThatDraft(): void {
		$stored = $this->stored(status: FlowVersion::STATUS_DRAFT);
		$entry = self::exported($stored);
		$entry['edges'] = [];
		$this->versions->expects($this->never())->method('createDraft');
		$this->flows->expects($this->once())->method('save')->willReturn($stored);

		$report = $this->portability()->import(document: [$entry]);

		$this->assertSame(FlowPortability::DRAFT_EXISTING, $report['flows'][0]['draft']);
		$this->assertSame(3, $report['flows'][0]['draftVersion']);
	}//end testChangedGraphOnADraftEditsThatDraft()

	/**
	 * A metadata change on a published flow is written without a draft.
	 *
	 * @return void
	 */
	public function testMetadataChangeNeedsNoDraft(): void {
		$stored = $this->stored();
		$entry = self::exported($stored);
		$entry['description'] = 'Now described';
		$this->versions->expects($this->never())->method('createDraft');
		$this->flows->expects($this->once())->method('save')->willReturn($stored);

		$report = $this->portability()->import(document: [$entry]);

		$this->assertSame(FlowPortability::ACTION_UPDATE, $report['flows'][0]['action']);
		$this->assertSame(['description'], $report['flows'][0]['changes']);
		$this->assertNull($report['flows'][0]['draft']);
		$this->assertFalse($report['flows'][0]['needsPublish']);
	}//end testMetadataChangeNeedsNoDraft()

	/**
	 * The configuration the import names becomes every flow's membership.
	 *
	 * @return void
	 */
	public function testImportConfigurationSetsMembership(): void {
		$stored = $this->stored();
		$entry = self::exported($stored);

		$report = $this->portability()->preview(document: [$entry], configuration: 'other-package');

		$this->assertSame(['configuration'], $report['flows'][0]['changes']);
	}//end testImportConfigurationSetsMembership()

	/**
	 * A flow the save refuses is reported failed and the rest are still imported.
	 *
	 * @return void
	 */
	public function testAFailedFlowDoesNotStopTheOthers(): void {
		$this->flows->method('save')->willReturnOnConsecutiveCalls(
			$this->throwException(new RuntimeException('refused by node rights')),
			(function (): Flow {
				$flow = new Flow();
				$flow->setUuid(self::OTHER_UUID);
				$flow->setVersion(1);
				return $flow;
			})()
		);

		$report = $this->portability()->import(document: [['name' => 'First'], ['name' => 'Second'], ['description' => 'no name']]);

		$this->assertSame(FlowPortability::ACTION_FAILED, $report['flows'][0]['action']);
		$this->assertSame('refused by node rights', $report['flows'][0]['message']);
		$this->assertSame(FlowPortability::ACTION_CREATE, $report['flows'][1]['action']);
		$this->assertSame(FlowPortability::ACTION_FAILED, $report['flows'][2]['action']);
		$this->assertSame(['create' => 1, 'update' => 0, 'unchanged' => 0, 'failed' => 2, 'needsPublish' => 1], $report['summary']);
	}//end testAFailedFlowDoesNotStopTheOthers()

	/**
	 * A document of another type is refused.
	 *
	 * @return void
	 */
	public function testOtherDocumentTypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->portability()->preview(document: ['type' => 'openregister.registers', 'flows' => []]);
	}//end testOtherDocumentTypeIsRefused()
}//end class
