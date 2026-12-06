<?php

declare(strict_types=1);

/**
 * LegalHoldService Unit Tests
 *
 * Tests the legal hold management service.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\LegalHoldService;
use OCA\OpenRegister\Service\Archival\LegalHoldRecords;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\HoldOrder;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * Test class for LegalHoldService
 */
class LegalHoldServiceTest extends TestCase {
	private MagicMapper&MockObject $objectMapper;
	private AuditTrailMapper&MockObject $auditTrailMapper;
	private IUserSession&MockObject $userSession;
	private IJobList&MockObject $jobList;
	private LoggerInterface&MockObject $logger;
	private LegalHoldService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->objectMapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['update'])
			->getMock();
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new LegalHoldService(
			new LegalHoldRecords($this->objectMapper, $this->auditTrailMapper),
			$this->userSession,
			$this->jobList,
			$this->logger
		);
	}

	/**
	 * Helper to set up a mock user.
	 */
	private function setupMockUser(string $uid = 'test-user'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}

	/**
	 * Helper to create a real ObjectEntity with retention.
	 */
	private function createObject(array $retention = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('test-uuid-123');
		$object->setRetention($retention);
		return $object;
	}

	/**
	 * Test placing a legal hold on an object.
	 */
	public function testPlaceHold(): void {
		$this->setupMockUser('archivaris-1');

		$object = $this->createObject();

		$this->objectMapper->expects($this->once())->method('update');

		$result = $this->service->placeHold($object, new HoldOrder('WOO-verzoek 2025-0142'));
		$this->assertSame($object, $result);
		$hold = $object->getRetention()['legalHold'];
		$this->assertTrue($hold['active']);
		$this->assertSame('WOO-verzoek 2025-0142', $hold['reason']);
		$this->assertSame('archivaris-1', $hold['placedBy']);
	}

	/**
	 * Test releasing a legal hold preserves history.
	 */
	public function testReleaseHold(): void {
		$this->setupMockUser('archivaris-2');

		$object = $this->createObject([
			'legalHold' => [
				'active' => true,
				'reason' => 'WOO-verzoek 2025-0142',
				'placedBy' => 'archivaris-1',
				'placedDate' => '2026-01-01T00:00:00+00:00',
				'history' => [],
			],
		]);

		$this->objectMapper->expects($this->once())->method('update');

		$result = $this->service->releaseHold($object, new HoldOrder('WOO-verzoek afgehandeld'));
		$this->assertSame($object, $result);
		$hold = $object->getRetention()['legalHold'];
		$this->assertFalse($hold['active']);
		$this->assertCount(1, $hold['history']);
		$this->assertSame('archivaris-2', $hold['history'][0]['releasedBy']);
	}

	/**
	 * Test hasActiveHold returns true when hold is active.
	 */
	public function testHasActiveHoldTrue(): void {
		$object = $this->createObject([
			'legalHold' => ['active' => true, 'reason' => 'test'],
		]);

		$this->assertTrue($this->service->hasActiveHold($object));
	}

	/**
	 * Test hasActiveHold returns false when no hold.
	 */
	public function testHasActiveHoldFalse(): void {
		$object = $this->createObject([]);

		$this->assertFalse($this->service->hasActiveHold($object));
	}

	/**
	 * Test hasActiveHold returns false when hold is released.
	 */
	public function testHasActiveHoldReleased(): void {
		$object = $this->createObject([
			'legalHold' => ['active' => false, 'reason' => 'old'],
		]);

		$this->assertFalse($this->service->hasActiveHold($object));
	}

	/**
	 * Test hasActiveHoldFromRetention works with raw retention data.
	 */
	public function testHasActiveHoldFromRetention(): void {
		$this->assertTrue(
			$this->service->hasActiveHoldFromRetention(['legalHold' => ['active' => true]])
		);

		$this->assertFalse(
			$this->service->hasActiveHoldFromRetention(['legalHold' => ['active' => false]])
		);

		$this->assertFalse(
			$this->service->hasActiveHoldFromRetention([])
		);
	}

	/**
	 * Test bulk hold queues a background job.
	 */
	public function testBulkPlaceHold(): void {
		$this->setupMockUser('admin');

		$this->jobList->expects($this->once())
			->method('add')
			->with(
				\OCA\OpenRegister\BackgroundJob\BulkLegalHoldJob::class,
				$this->callback(function (array $args): bool {
					return $args['schemaId'] === 42
						&& $args['registerId'] === 10
						&& $args['reason'] === 'Rekenkameronderzoek'
						&& $args['placedBy'] === 'admin';
				})
			);

		$this->service->bulkPlaceHold(new RegisterSchemaRef(10, 42), 'Rekenkameronderzoek');
	}

	/**
	 * Test system user fallback when no user session.
	 */
	public function testPlaceHoldSystemUser(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$object = $this->createObject();

		$this->objectMapper->expects($this->once())->method('update');

		$this->service->placeHold($object, new HoldOrder('System hold'));
		$this->assertSame('system', $object->getRetention()['legalHold']['placedBy']);
	}
}
