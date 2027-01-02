<?php

/**
 * Unit tests for ReadHistoryService: the one read registration and the read
 * history behind the `_recent` lens.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleResolverInterface;
use OCA\OpenRegister\Service\Audit\RuleDigest;
use OCA\OpenRegister\Service\Interaction\ReadHistoryService;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingReadLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use OCA\OpenRegister\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Interaction\ReadHistoryService::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch::class)]
class ReadHistoryServiceTest extends TestCase {

	/**
	 * @var AuditTrailMapper&MockObject
	 */
	private $auditTrails;

	/**
	 * @var SettingsService&MockObject
	 */
	private $settings;

	/**
	 * @var ProcessingReadLogInterface&MockObject
	 */
	private $processingLog;

	/**
	 * Build fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->auditTrails = $this->createMock(AuditTrailMapper::class);
		$this->settings = $this->createMock(SettingsService::class);
		$this->processingLog = $this->createMock(ProcessingReadLogInterface::class);
	}//end setUp()

	/**
	 * The service under test, with the audit trail on or off.
	 *
	 * @param bool|null $auditOn True/false for the setting, null for an unreadable setting.
	 *
	 * @return ReadHistoryService
	 */
	private function service(?bool $auditOn = true, ?ReadRuleResolverInterface $readRules = null): ReadHistoryService {
		if ($auditOn === null) {
			$this->settings->method('getRetentionSettingsOnly')->willThrowException(new \Exception('no settings'));
		} else {
			$this->settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => $auditOn]);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => $id === ProcessingReadLogInterface::class ? $this->processingLog : null
		);

		return new ReadHistoryService(
			auditTrails: $this->auditTrails,
			settings: $this->settings,
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			readRules: $readRules
		);
	}//end service()

	/**
	 * A read a rule mediated writes that rule's digest and schema version on the `read` row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function testAMediatedReadWritesTheRuleDigestAndVersion(): void {
		$object = new ObjectEntity();
		$rule = ['group' => 'behandelaars', 'match' => ['afdeling' => '$activeDepartment']];
		$readRules = $this->createMock(ReadRuleResolverInterface::class);
		$readRules->expects($this->once())->method('resolve')->with($object)
			->willReturn(new ReadRuleMatch(rule: $rule, digest: RuleDigest::ofEntry(entry: $rule), version: '1.4.0'));
		$row = new AuditTrail();
		$this->auditTrails->expects($this->once())->method('deferRead')
			->with($object, RuleDigest::ofEntry(entry: $rule), '1.4.0')
			->willReturn($row);

		$this->assertSame($row, $this->service(readRules: $readRules)->registerAuditRead(object: $object));
	}//end testAMediatedReadWritesTheRuleDigestAndVersion()

	/**
	 * A read no rule mediated writes a `read` row without a digest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function testAnUnmediatedReadWritesNoDigest(): void {
		$object = new ObjectEntity();
		$readRules = $this->createMock(ReadRuleResolverInterface::class);
		$readRules->method('resolve')->willReturn(null);
		$this->auditTrails->expects($this->once())->method('deferRead')->with($object, null, null)->willReturn(new AuditTrail());

		$this->service(readRules: $readRules)->registerAuditRead(object: $object);
	}//end testAnUnmediatedReadWritesNoDigest()

	/**
	 * An audited read writes exactly one `read` row.
	 *
	 * @return void
	 */
	public function testAnAuditedReadWritesOneReadRow(): void {
		$object = new ObjectEntity();
		$row = new AuditTrail();
		$this->auditTrails->expects($this->once())
			->method('deferRead')
			->with($object, null, null)
			->willReturn($row);

		$this->assertSame($row, $this->service()->registerAuditRead(object: $object));
	}//end testAnAuditedReadWritesOneReadRow()

	/**
	 * The audit trail switched off writes nothing.
	 *
	 * @return void
	 */
	public function testAuditOffWritesNothing(): void {
		$this->auditTrails->expects($this->never())->method('deferRead');

		$this->assertNull($this->service(auditOn: false)->registerAuditRead(object: new ObjectEntity()));
	}//end testAuditOffWritesNothing()

	/**
	 * An unreadable setting keeps the audit trail on, as GetObject always did.
	 *
	 * @return void
	 */
	public function testAnUnreadableSettingKeepsAuditOn(): void {
		$this->auditTrails->expects($this->once())->method('deferRead')->willReturn(new AuditTrail());

		$this->service(auditOn: null)->registerAuditRead(object: new ObjectEntity());
	}//end testAnUnreadableSettingKeepsAuditOn()

	/**
	 * A processing-log read goes to the processing log port and is flushed,
	 * even with the audit trail switched off.
	 *
	 * The AVG log must not follow the instance audit switch: this is the
	 * property that kept its storage separate.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-the-audit-trail-is-off-and-personal-data-is-read
	 *
	 * @return void
	 */
	public function testAProcessingReadIsLoggedEvenWithAuditOff(): void {
		$object = new ObjectEntity();
		$this->processingLog->expects($this->once())->method('recordRead')->with($object, new ProcessingRead(action: 'read'));
		$this->processingLog->expects($this->never())->method('flush');
		$this->auditTrails->expects($this->never())->method('deferRead');

		$this->service(auditOn: false)->registerProcessingRead(object: $object);
	}//end testAProcessingReadIsLoggedEvenWithAuditOff()

	/**
	 * A detail read and two relation reads record three entries during rendering
	 * and write nothing; one flush when the request ends writes the batch.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-one-request-flushes-as-one-batch
	 *
	 * @return void
	 */
	public function testOneRequestFlushesTheProcessingLogOnceAfterRendering(): void {
		$this->processingLog->expects($this->exactly(3))->method('recordRead');
		$this->processingLog->expects($this->once())->method('flush');
		$service = $this->service();

		$service->registerProcessingRead(object: new ObjectEntity());
		$service->registerProcessingRead(object: new ObjectEntity());
		$service->registerProcessingRead(object: new ObjectEntity());
		$service->flushProcessingLog();
	}//end testOneRequestFlushesTheProcessingLogOnceAfterRendering()

	/**
	 * A long-running process flushes every PENDING_READS_MAX entries instead of
	 * holding them all until it ends.
	 *
	 * @return void
	 */
	public function testALongRunFlushesWhenTheCapIsReached(): void {
		$this->processingLog->expects($this->once())->method('flush');
		$service = $this->service();

		for ($i = 0; $i < ReadHistoryService::PENDING_READS_MAX; $i++) {
			$service->registerProcessingRead(object: new ObjectEntity());
		}
	}//end testALongRunFlushesWhenTheCapIsReached()

	/**
	 * A flush that fails when the request ends is swallowed: the response is gone.
	 *
	 * @return void
	 */
	public function testAFailingEndOfRequestFlushIsSwallowed(): void {
		$this->processingLog->method('flush')->willThrowException(new \RuntimeException('db down'));

		$this->service()->flushProcessingLog();
		$this->addToAssertionCount(1);
	}//end testAFailingEndOfRequestFlushIsSwallowed()

	/**
	 * A failing processing log never breaks the read.
	 *
	 * @return void
	 */
	public function testAFailingProcessingLogIsSwallowed(): void {
		$this->processingLog->method('recordRead')->willThrowException(new \RuntimeException('db down'));

		$this->service()->registerProcessingRead(object: new ObjectEntity());
		$this->addToAssertionCount(1);
	}//end testAFailingProcessingLogIsSwallowed()

	/**
	 * The lens answers the caller's history when the audit trail is on.
	 *
	 * @return void
	 */
	public function testTheLensAnswersTheHistory(): void {
		$views = ['uuid-b' => '2026-10-09T10:00:00+00:00', 'uuid-a' => '2026-10-08T09:00:00+00:00'];
		$this->auditTrails->expects($this->once())
			->method('findLatestReadsByUser')
			->with('alice', ReadHistoryService::HISTORY_LIMIT)
			->willReturn($views);

		$this->assertSame(
			['available' => true, 'reason' => null, 'views' => $views],
			$this->service()->resolveRecentLens(userId: 'alice')
		);
	}//end testTheLensAnswersTheHistory()

	/**
	 * Audit off: an empty lens that says why, and no history is read, the
	 * processing log included.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-the-recent-lens-never-reads-the-processing-log
	 *
	 * @return void
	 */
	public function testAuditOffIsAnEmptyLensWithAReason(): void {
		$this->auditTrails->expects($this->never())->method('findLatestReadsByUser');
		$this->processingLog->expects($this->never())->method($this->anything());

		$this->assertSame(
			['available' => false, 'reason' => 'audit-trail-disabled', 'views' => []],
			$this->service(auditOn: false)->resolveRecentLens(userId: 'alice')
		);
	}//end testAuditOffIsAnEmptyLensWithAReason()

	/**
	 * Anonymous: empty, with its own reason.
	 *
	 * @return void
	 */
	public function testAnonymousIsAnEmptyLens(): void {
		$this->auditTrails->expects($this->never())->method('findLatestReadsByUser');

		$this->assertSame(
			['available' => false, 'reason' => 'anonymous', 'views' => []],
			$this->service()->resolveRecentLens(userId: null)
		);
	}//end testAnonymousIsAnEmptyLens()

	/**
	 * A failed lookup is reported, not dressed up as an empty history.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsReported(): void {
		$this->auditTrails->method('findLatestReadsByUser')->willThrowException(new \RuntimeException('db down'));

		$this->assertSame(
			['available' => false, 'reason' => 'read-history-unavailable', 'views' => []],
			$this->service()->resolveRecentLens(userId: 'alice')
		);
	}//end testAFailedLookupIsReported()
}//end class
