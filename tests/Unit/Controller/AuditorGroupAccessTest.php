<?php

/**
 * The auditor group an administrator names reads the instance-wide trails, and nothing more.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\AuditTrailController;
use OCA\OpenRegister\Controller\SearchTrailController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Service\Audit\AuditorGroup;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AuditTrailControllerFactory;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SearchTrailControllerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Members of the auditor group read; they do not export or delete; without a group only administrators read.
 */
final class AuditorGroupAccessTest extends TestCase {

	/**
	 * The audit trail mapper the reads go through.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper&MockObject $audit;

	/**
	 * The search trail mapper the clear-all would go through.
	 *
	 * @var SearchTrailMapperInterface&MockObject
	 */
	private SearchTrailMapperInterface&MockObject $searchMapper;

	protected function setUp(): void {
		parent::setUp();
		$this->audit = $this->createMock(AuditTrailMapper::class);
		$this->searchMapper = $this->createMock(SearchTrailMapperInterface::class);
	}//end setUp()

	/**
	 * A session for one user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUserSession
	 */
	private function session(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	/**
	 * A group manager where `admin` administers and `ann` is in `auditors`.
	 *
	 * @return IGroupManager
	 */
	private function groupManager(): IGroupManager {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => $uid === 'ann' && $group === 'auditors'
		);

		return $groups;
	}//end groups()

	/**
	 * The auditor group as stored.
	 *
	 * @param string $stored The stored group id.
	 *
	 * @return AuditorGroup
	 */
	private function auditors(string $stored): AuditorGroup {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($stored);

		return new AuditorGroup($config, $this->groupManager());
	}//end auditors()

	/**
	 * A request answering the given parameters.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params = []): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($params[$key] ?? $default)
		);
		$request->method('getParams')->willReturn($params);

		return $request;
	}//end request()

	/**
	 * The audit trail controller for one caller.
	 *
	 * @param string               $uid    The caller.
	 * @param string               $stored The stored auditor group.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return AuditTrailController
	 */
	private function auditController(string $uid, string $stored, array $params = []): AuditTrailController {
		return AuditTrailControllerFactory::create(
			'openregister',
			$this->request($params),
			$this->createMock(LogService::class),
			$this->audit,
			$this->createMock(AuditHashService::class),
			$this->session($uid),
			$this->groupManager(),
			$this->createMock(ReadableAuditTrailLister::class),
			$this->createMock(AuditTrailPageService::class),
			$this->createMock(ObjectHistoryForReaders::class),
			auditorGroup: $this->auditors($stored)
		);
	}//end auditController()

	/**
	 * The search trail controller for one caller.
	 *
	 * @param string $uid    The caller.
	 * @param string $stored The stored auditor group.
	 *
	 * @return SearchTrailController
	 */
	private function searchController(string $uid, string $stored): SearchTrailController {
		$service = $this->createMock(SearchTrailServiceInterface::class);
		$service->method('getSearchStatistics')->willReturn(['total_searches' => 3]);

		return SearchTrailControllerFactory::create(
			'openregister',
			$this->request(),
			$service,
			$this->searchMapper,
			$this->session($uid),
			$this->groupManager(),
			auditorGroup: $this->auditors($stored)
		);
	}//end searchController()

	/**
	 * A member of the auditor group reads the instance-wide trail; someone outside it gets 403.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#an-auditor-reads-the-instance-wide-audit-trail
	 */
	public function testAnAuditorReadsTheInstanceWideAuditTrail(): void {
		self::assertSame(200, $this->auditController(uid: 'ann', stored: 'auditors')->index()->getStatus());
		self::assertSame(403, $this->auditController(uid: 'bob', stored: 'auditors')->index()->getStatus());
	}//end testAnAuditorReadsTheInstanceWideAuditTrail()

	/**
	 * An auditor reads the processing register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#an-auditor-reads-the-instance-wide-audit-trail
	 */
	public function testAnAuditorReadsTheProcessingRegister(): void {
		$this->audit->expects($this->once())->method('getProcessingActivities')->willReturn([]);

		self::assertSame(200, $this->auditController(uid: 'ann', stored: 'auditors')->processingActivities()->getStatus());
	}//end testAnAuditorReadsTheProcessingRegister()

	public function testAnAuditorSearchesTheTrailForASubject(): void {
		$this->audit->expects($this->once())->method('findByIdentifier')->with('123456789')->willReturn([]);

		$response = $this->auditController(uid: 'ann', stored: 'auditors', params: ['identifier' => '123456789'])->subjectAuditTrail();

		self::assertSame(200, $response->getStatus());
	}//end testAnAuditorSearchesTheTrailForASubject()

	/**
	 * An auditor reads the search trail statistics.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#an-auditor-reads-the-instance-wide-audit-trail
	 */
	public function testAnAuditorReadsTheSearchTrailStatistics(): void {
		$response = $this->searchController(uid: 'ann', stored: 'auditors')->statistics();

		self::assertSame(200, $response->getStatus());
		self::assertSame(3, $response->getData()['total_searches']);
	}//end testAnAuditorReadsTheSearchTrailStatistics()

	/**
	 * An auditor who is not an administrator cannot export the audit trail.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#an-auditor-cannot-export-or-delete
	 */
	public function testAnAuditorCannotExportTheAuditTrail(): void {
		self::assertSame(403, $this->auditController(uid: 'ann', stored: 'auditors')->export()->getStatus());
	}//end testAnAuditorCannotExportTheAuditTrail()

	/**
	 * An auditor who is not an administrator cannot clear the search trail.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#an-auditor-cannot-export-or-delete
	 */
	public function testAnAuditorCannotClearTheSearchTrail(): void {
		$this->searchMapper->expects($this->never())->method('clearAllLogs');

		self::assertSame(403, $this->searchController(uid: 'ann', stored: 'auditors')->clearAll()->getStatus());
	}//end testAnAuditorCannotClearTheSearchTrail()

	public function testSomeoneOutsideTheGroupIsRefused(): void {
		$this->audit->expects($this->never())->method('getProcessingActivities');

		self::assertSame(403, $this->auditController(uid: 'bob', stored: 'auditors')->processingActivities()->getStatus());
		self::assertSame(403, $this->searchController(uid: 'bob', stored: 'auditors')->statistics()->getStatus());
	}//end testSomeoneOutsideTheGroupIsRefused()

	/**
	 * Without a stored auditor group a non-admin is refused and an administrator reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#without-an-auditor-group-only-administrators-read
	 */
	public function testWithoutAnAuditorGroupOnlyAdministratorsRead(): void {
		$this->audit->expects($this->once())->method('getProcessingActivities')->willReturn([]);

		self::assertSame(403, $this->auditController(uid: 'ann', stored: '')->processingActivities()->getStatus());
		self::assertSame(403, $this->auditController(uid: 'ann', stored: '')->index()->getStatus());
		self::assertSame(200, $this->auditController(uid: 'admin', stored: '')->processingActivities()->getStatus());
	}//end testWithoutAnAuditorGroupOnlyAdministratorsRead()
}//end class
