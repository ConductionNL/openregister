<?php

/**
 * AuditHistoryObject: the checks an administrator's object-history read passes first,
 * the read purpose and the object living at the asked register and schema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\AuditHistoryObject;
use OCA\OpenRegister\Controller\Support\AuditTrailControllerServices;
use OCA\OpenRegister\Controller\Support\AuditTrailLog;
use OCA\OpenRegister\Controller\Support\AuditTrailMappers;
use OCA\OpenRegister\Controller\Support\AuditTrailPlatform;
use OCA\OpenRegister\Controller\Support\AuditTrailReaders;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCA\OpenRegister\Service\LogService;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
 */
class AuditHistoryObjectTest extends TestCase {

	/**
	 * The reader-scoped history, mocked.
	 *
	 * @var ObjectHistoryForReadersInterface&MockObject
	 */
	private ObjectHistoryForReadersInterface&MockObject $history;

	/**
	 * The user session, mocked.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The group manager, mocked.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The log service, mocked.
	 *
	 * @var LogService&MockObject
	 */
	private LogService&MockObject $logs;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->history = $this->createMock(ObjectHistoryForReadersInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->logs = $this->createMock(LogService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function services(): AuditTrailControllerServices {
		return new AuditTrailControllerServices(
			mappers: new AuditTrailMappers(auditTrailMapper: $this->createMock(AuditTrailMapper::class)),
			log: new AuditTrailLog(
				logService: $this->logs,
				auditHashService: $this->createMock(AuditHashServiceInterface::class),
				readableLister: $this->createMock(ReadableAuditTrailListerInterface::class),
				auditPage: $this->createMock(AuditTrailPageServiceInterface::class),
				logger: $this->logger
			),
			readers: new AuditTrailReaders(
				historyForReaders: $this->history,
				revealMasker: null
			),
			platform: new AuditTrailPlatform(
				userSession: $this->session,
				groupManager: $this->groups
			)
		);
	}

	private function object(string $register, string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);
		return $object;
	}

	private function objects(mixed $found, ?Register $register = null): ObjectOperationsInterface&MockObject {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		if ($found instanceof \Exception) {
			$objects->method('find')->willThrowException($found);
		} else {
			$objects->method('find')->willReturn($found);
		}
		$objects->method('getCurrentRegisterEntity')->willReturn($register);
		$objects->method('getCurrentSchemaEntity')->willReturn(null);
		return $objects;
	}

	private function ref(): ObjectRef {
		return new ObjectRef(register: 'Zaken', schema: 'zaak', id: 'case-1');
	}

	public function testAnObjectThatLivesAtTheAskedRouteIsNotRefused(): void {
		$objects = $this->objects(found: $this->object(register: 'ZAKEN', schema: 'ZAAK'));
		$objects->expects($this->once())->method('setRegister')->with('Zaken');
		$objects->expects($this->once())->method('setSchema')->with('zaak');

		$this->assertNull((new AuditHistoryObject(services: $this->services()))->adminLogsRefusal($this->ref(), $objects));
	}

	public function testTheRouteIsComparedWithTheResolvedRegisterId(): void {
		$register = new Register();
		$register->setId(12);
		$history = new AuditHistoryObject(services: $this->services());

		$atId = $this->objects(found: $this->object(register: '12', schema: 'zaak'), register: $register);
		$this->assertNull($history->adminLogsRefusal($this->ref(), $atId));

		$atSlug = $this->objects(found: $this->object(register: 'zaken', schema: 'zaak'), register: $register);
		$this->assertSame(404, $history->adminLogsRefusal($this->ref(), $atSlug)?->getStatus());
	}

	public function testAnObjectOfAnotherRegisterOrSchemaIsNotFound(): void {
		$history = new AuditHistoryObject(services: $this->services());

		$otherRegister = $this->objects(found: $this->object(register: 'other', schema: 'zaak'));
		$response = $history->adminLogsRefusal($this->ref(), $otherRegister);
		$this->assertSame(404, $response?->getStatus());
		$this->assertSame(['message' => 'Object does not belong to specified register/schema'], $response->getData());

		$otherSchema = $this->objects(found: $this->object(register: 'zaken', schema: 'besluit'));
		$this->assertSame(404, $history->adminLogsRefusal($this->ref(), $otherSchema)?->getStatus());
	}

	public function testAMissingObjectIsNotFound(): void {
		$response = (new AuditHistoryObject(services: $this->services()))->adminLogsRefusal($this->ref(), $this->objects(found: null));

		$this->assertSame(404, $response?->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());
	}

	public function testAnAmbiguousIdentifierIsAConflict(): void {
		$objects = $this->objects(found: new MultipleObjectsReturnedException('two'));

		$this->assertSame(409, (new AuditHistoryObject(services: $this->services()))->adminLogsRefusal($this->ref(), $objects)?->getStatus());
	}

	public function testAFailingLookupIsLoggedAndNotFound(): void {
		$this->logger->expects($this->once())->method('error');

		$objects = $this->objects(found: new \RuntimeException('db down'));

		$response = (new AuditHistoryObject(services: $this->services()))->adminLogsRefusal($this->ref(), $objects);

		$this->assertSame(404, $response?->getStatus());
	}

	public function testARefusedPurposeAnswersBeforeTheObjectIsLookedUp(): void {
		$this->history->expects($this->once())->method('enforcePurposeOnRoute')->with('Zaken', 'zaak')
			->willThrowException(new PurposeRefusedException(rule: 'bsn-read', reason: 'No purpose given.'));
		$objects = $this->objects(found: null);
		$objects->expects($this->never())->method('find');

		$response = (new AuditHistoryObject(services: $this->services()))->adminLogsRefusal($this->ref(), $objects);

		$this->assertSame(403, $response?->getStatus());
		$this->assertSame('bsn-read', $response->getData()['rule']);
	}

	public function testAnAllowedPurposeIsNoRefusal(): void {
		$this->history->expects($this->once())->method('enforcePurposeOnRoute');

		$this->assertNull((new AuditHistoryObject(services: $this->services()))->purposeRefusal('zaken', 'zaak'));
	}
}
