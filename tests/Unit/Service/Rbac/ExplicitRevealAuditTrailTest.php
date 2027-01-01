<?php

/**
 * The single audit entry and every audit export show an explicit-reveal value
 * masked, for administrators too.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Tests\Support\AuditTrailListing;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AuditTrailControllerFactory;
use OCA\OpenRegister\Controller\AuditTrailController;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose;
use OCA\OpenRegister\Service\Audit\ObjectHistoryServices;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\Audit\ReadEventVisibility;
use OCA\OpenRegister\Service\Audit\HistoryEntryRedactor;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Audit\TrailPageOptions;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Tests\Support\BuildsAuditCursors;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;
use OCA\OpenRegister\Db\Register;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\LogService::class)]
#[CoversClass(\OCA\OpenRegister\Controller\AuditTrailController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailLog::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReaders::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailControllerServices::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadableTrailBatchReader::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealChangeMask::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionDialect::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\HistoryEntryRedactor::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ReadableAuditCursor::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AdministratorOnlyGate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TrailPageOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\LogExportFormatter::class)]
#[UsesClass(\OCA\OpenRegister\Service\LogObjectInTable::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\HistoryRedactionRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ObjectHistoryPurpose::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ReadableObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ReadableTrailPageRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ReadableTrailRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProtectedPropertyRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\SpreadsheetCell::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ReadableTrailBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditorOrAdminGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditExports::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditHistoryObject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditListParams::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditLookupFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogPages::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectTrails::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditOffsetPages::class)]
#[\PHPUnit\Framework\Attributes\UsesTrait(\OCA\OpenRegister\Controller\Support\AuditPagingTrait::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailDesks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Audit\HistoryWriteOnlyStripper::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldAudience::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyRuleEvaluation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\StateHiddenProperties::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Support\NameList::class)]
class ExplicitRevealAuditTrailTest extends TestCase {

	use BuildsStateFieldRuleResolver;
	use BuildsAuditCursors;

	private const BSN = '123457609';

	private const MASK = '*****7609';

	/**
	 * An audit entry changing the explicit-reveal BSN.
	 *
	 * @return AuditTrail The entry.
	 */
	private function entry(): AuditTrail {
		$entry = new AuditTrail();
		$entry->setId(1);
		$entry->setSchema(7);
		$entry->setAction('update');
		$entry->setChanged(['citizenServiceNumber' => ['old' => null, 'new' => self::BSN]]);

		return $entry;
	}//end entry()

	/**
	 * A log service whose schema mapper knows the person schema.
	 *
	 * @param AuditTrailMapper $trails The audit mapper.
	 *
	 * @return LogService The service.
	 */
	private function logService(AuditTrailMapper $trails): LogService {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(
			[
				'displayName' => ['type' => 'string'],
				'citizenServiceNumber' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']],
			]
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		return new LogService(
			$trails,
			new SchemaCatalog($this->createMock(RegisterMapper::class), $schemas, $this->createMock(MagicMapper::class)),
			new \OCA\OpenRegister\Service\Rbac\ExplicitRevealTrailMasker(schemaMapper: $schemas),
			new \OCA\OpenRegister\Service\LogExportFormatter()
		);
	}//end logService()

	/**
	 * GET /api/audit-trails/{id} shows the explicit value masked to an administrator.
	 *
	 * @return void
	 */
	public function testTheSingleEntryShowsItMasked(): void {
		$trails = $this->createMock(AuditTrailMapper::class);
		$trails->method('find')->willReturn($this->entry());
		$logService = $this->logService(trails: $trails);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$controller = AuditTrailControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$logService,
			$trails,
			$this->createMock(AuditHashService::class),
			$session,
			$groups,
			$this->createMock(ReadableAuditTrailLister::class),
			$this->createMock(AuditTrailPageService::class),
			$this->createMock(ObjectHistoryForReaders::class)
		);

		$response = $controller->show(id: 1);
		$encoded  = (string)json_encode(value: $response->getData());

		$this->assertSame(200, $response->getStatus());
		$this->assertStringNotContainsString(self::BSN, $encoded);
		$this->assertStringContainsString(self::MASK, $encoded);
	}//end testTheSingleEntryShowsItMasked()

	/**
	 * Every export format (the list export, the page export and the export job
	 * all render through exportRows) carries the mask, not the value.
	 *
	 * @return void
	 */
	public function testTheExportShowsItMasked(): void {
		$logService = $this->logService(trails: $this->createMock(AuditTrailMapper::class));

		foreach (['csv', 'json', 'xml', 'txt'] as $format) {
			$file = $logService->exportRows(format: $format, logs: [$this->entry()], config: ['includeChanges' => true]);

			$this->assertStringNotContainsString(self::BSN, (string)$file['content'], $format);
			$this->assertStringContainsString(self::MASK, (string)$file['content'], $format);
		}
	}//end testTheExportShowsItMasked()

	/**
	 * The list export reads its rows itself and masks them the same way.
	 *
	 * @return void
	 */
	public function testTheListExportShowsItMasked(): void {
		$trails = $this->createMock(AuditTrailMapper::class);
		$trails->method('findTrail')->willReturn([$this->entry()]);

		$file = $this->logService(trails: $trails)->exportLogs(format: 'json', config: ['includeChanges' => true]);

		$this->assertStringNotContainsString(self::BSN, (string)$file['content']);
	}//end testTheListExportShowsItMasked()
	/**
	 * The person schema, its BSN explicit-reveal.
	 *
	 * @return Schema The schema.
	 */
	private function personSchema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(['citizenServiceNumber' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']]]);

		return $schema;
	}//end personSchema()

	/**
	 * An administrator controller over this log service and audit mapper.
	 *
	 * @param LogService       $logService The log service.
	 * @param AuditTrailMapper $trails     The audit mapper.
	 * @param IRequest|null    $request    The request.
	 *
	 * @return AuditTrailController The controller.
	 */
	private function adminController(LogService $logService, AuditTrailMapper $trails, ?IRequest $request = null): AuditTrailController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		return AuditTrailControllerFactory::create(
			'openregister',
			($request ?? $this->createMock(IRequest::class)),
			$logService,
			$trails,
			$this->createMock(AuditHashService::class),
			$session,
			$groups,
			$this->createMock(ReadableAuditTrailLister::class),
			$this->createMock(AuditTrailPageService::class),
			$this->createMock(ObjectHistoryForReaders::class)
		);
	}//end adminController()

	/**
	 * The scoped trail a non-administrator reads (`readable`) shows it masked.
	 *
	 * @return void
	 */
	public function testTheReadableTrailShowsItMasked(): void {
		$entry = $this->entry();
		$entry->setObjectUuid('obj-1');
		$trails = $this->createMock(AuditTrailMapper::class);
		$trails->method('findTrail')->willReturnCallback(AuditTrailListing::positional(
			static function (?int $limit = null, ?int $offset = null) use ($entry): array {
				if (($offset ?? 0) > 0) {
					return [];
				}

				return [$entry];
			}
		));
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('5');
		$object->setSchema('7');
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findMultiple')->willReturn([$object]);
		$access = $this->createMock(ObjectReadAccessInterface::class);
		$access->method('readableUnlogged')->willReturn($object);
		$access->method('schemaOf')->willReturn($this->personSchema());
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn(new Register());
		$reads = $this->createMock(ReadEventVisibility::class);
		$reads->method('maySeeReadEvents')->willReturn(true);
		$session = $this->createMock(IUserSession::class);
		$groups = $this->createMock(IGroupManager::class);
		$properties = new PropertyRbacHandler(caller: new \OCA\OpenRegister\Service\PropertyRbacCaller($session, $groups), rules: new \OCA\OpenRegister\Service\PropertyRbacRules($this->createMock(ConditionMatcher::class), self::stateFieldRuleResolver($session, $groups)), logger: $this->createMock(LoggerInterface::class));

		$lister = new ReadableAuditTrailLister(
			auditTrailMapper: $trails,
			objectMapper: $objects,
			history: new ObjectHistoryForReaders(
				$access,
				new ObjectHistoryServices(
					$trails,
					new HistoryEntryRedactor($properties, new \OCA\OpenRegister\Service\Rbac\ExplicitReveal()),
					new ObjectHistoryPurpose($registers, $this->createMock(PurposeGuard::class))
				),
				$reads
			),
			cursors: $this->auditCursors()
		);
		$encoded = (string)json_encode(value: $lister->page(userId: 'alice', options: new TrailPageOptions(limit: 20)));

		$this->assertStringContainsString('obj-1', $encoded);
		$this->assertStringNotContainsString(self::BSN, $encoded);
	}//end testTheReadableTrailShowsItMasked()

	/**
	 * The administrator's history of one object shows it masked.
	 *
	 * @return void
	 */
	public function testTheAdminObjectHistoryShowsItMasked(): void {
		$real = $this->logService(trails: $this->createMock(AuditTrailMapper::class));
		$logService = $this->createMock(LogService::class);
		$logService->method('getLogs')->willReturn([$this->entry()]);
		$logService->method('count')->willReturn(1);
		$logService->method('maskExplicitReveal')->willReturnCallback(
			static fn (array $entries): array => $real->maskExplicitReveal(entries: $entries)
		);
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);

		$trails   = $this->createMock(AuditTrailMapper::class);
		$response = $this->adminController(logService: $logService, trails: $trails, request: $request)
			->objects(register: 'brp', schema: 'person', id: 'obj-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertStringNotContainsString(self::BSN, (string)json_encode(value: $response->getData()));
	}//end testTheAdminObjectHistoryShowsItMasked()

	/**
	 * The subject audit trail shows it masked.
	 *
	 * @return void
	 */
	public function testTheSubjectAuditTrailShowsItMasked(): void {
		$trails = $this->createMock(AuditTrailMapper::class);
		// The mapper's real shape: raw rows grouped by schema id, `changed` as JSON text.
		$trails->method('findByIdentifier')->willReturn(
			[
				'7' => [
					[
						'id' => 1,
						'schema' => '7',
						'action' => 'update',
						'changed' => json_encode(value: ['citizenServiceNumber' => ['old' => null, 'new' => self::BSN]]),
					],
				],
			]
		);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn('123457609');

		$response = $this->adminController(logService: $this->logService(trails: $trails), trails: $trails, request: $request)
			->subjectAuditTrail();

		$row     = $response->getData()['7'][0];
		$changed = json_decode(json: $row['changed'], associative: true);

		$this->assertIsString($row['changed'], 'the raw row keeps its JSON text');
		$this->assertSame(self::MASK, $changed['citizenServiceNumber']['new']);
		$this->assertStringNotContainsString(self::BSN, $row['changed']);
	}//end testTheSubjectAuditTrailShowsItMasked()

	/**
	 * An entry naming no schema masks every value, a list value included.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutASchemaAndAListValueAreMasked(): void {
		$masker = new ExplicitRevealTrailMasker(schemaMapper: $this->createMock(SchemaMapper::class));
		$rows   = $masker->mask(entries: [['schema' => null, 'changed' => ['pin' => '4321']], ['schema' => '', 'changed' => ['codes' => ['123457609']]]]);

		$this->assertSame('*****', $rows[0]['changed']['pin']);
		$this->assertSame('*****', $rows[1]['changed']['codes']);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($this->personSchema());
		$listed = (new ExplicitRevealTrailMasker(schemaMapper: $schemas))->mask(
			entries: [['schema' => 7, 'changed' => ['citizenServiceNumber' => ['123457609', '987654321']]]]
		);
		$this->assertSame('*****', $listed[0]['changed']['citizenServiceNumber']);
	}//end testAnEntryWithoutASchemaAndAListValueAreMasked()
}//end class
