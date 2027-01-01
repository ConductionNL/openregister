<?php

/**
 * Tail tests for AuditTrailController::objectLogs(): the anonymous caller and the doelbinding refusal.
 *
 * A caller without a session is not in the admin group, so the object's history is answered through
 * the reader route like any non-admin's. When that reader route refuses on purpose binding, the
 * refusal's own status and body are the answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\AuditTrailController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AuditTrailControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(AuditTrailController::class)]
#[UsesClass(ObjectRef::class)]
#[UsesClass(PurposeRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailLog::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReaders::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TrailPageOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditExports::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditHistoryObject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditListParams::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditLookupFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogPages::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectLogs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditObjectTrails::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditOffsetPages::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailDesks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\AuditTrailReads::class)]
final class AuditTrailControllerTailTest extends TestCase {

	private IRequest&MockObject $request;

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	private ObjectHistoryForReaders&MockObject $history;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturn([]);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->history = $this->createMock(ObjectHistoryForReaders::class);
	}

	private function controller(): AuditTrailController {
		return AuditTrailControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(LogService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(AuditHashService::class),
			$this->userSession,
			$this->groupManager,
			$this->createMock(ReadableAuditTrailLister::class),
			$this->createMock(AuditTrailPageService::class),
			$this->history,
			null,
			$this->createMock(LoggerInterface::class)
		);
	}

	public function testAnAnonymousCallerIsAnsweredThroughTheReaderRoute(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->groupManager->expects($this->never())->method('getUserGroupIds');
		$this->history->expects($this->once())->method('page')
			->with(new ObjectRef(register: 'reg', schema: 'sch', id: 'obj-1'), $this->anything())
			->willReturn(null);

		$response = $this->controller()->objectLogs(id: 'obj-1', register: 'reg', schema: 'sch', objectService: $this->createMock(ObjectService::class));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['message' => 'Object not found'], $response->getData());
	}

	public function testAReaderRefusedOnPurposeGetsTheRefusalsStatusAndBody(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$refusal = new PurposeRefusedException(rule: PurposeRefusedException::RULE_MISSING, reason: 'no purpose', purpose: null);
		$this->history->method('page')->willThrowException($refusal);

		$response = $this->controller()->objectLogs(id: 'obj-1', register: 'reg', schema: 'sch', objectService: $this->createMock(ObjectService::class));

		$this->assertSame($refusal->getStatusCode(), $response->getStatus());
		$this->assertSame($refusal->toResponseBody(), $response->getData());
	}
}
