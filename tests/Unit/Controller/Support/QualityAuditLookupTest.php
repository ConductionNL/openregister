<?php

/**
 * Unit tests for QualityAuditLookup.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AdministratorOnlyGate;
use OCA\OpenRegister\Controller\Support\QualityAuditLookup;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditMapperInterface;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Db\QualityAuditRunMapperInterface;
use OCA\OpenRegister\Service\Quality\QualityAuditStores;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The lookup answers with the audit or run for an administrator, 403 for anyone else and 404 for an unknown id.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\QualityAuditLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AdministratorOnlyGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\QualityAuditStores::class)]
#[UsesClass(\OCA\OpenRegister\Db\QualityAudit::class)]
#[UsesClass(\OCA\OpenRegister\Db\QualityAuditRun::class)]
class QualityAuditLookupTest extends TestCase {

	/**
	 * The audit store.
	 *
	 * @var QualityAuditMapperInterface&MockObject
	 */
	private QualityAuditMapperInterface&MockObject $audits;

	/**
	 * The run store.
	 *
	 * @var QualityAuditRunMapperInterface&MockObject
	 */
	private QualityAuditRunMapperInterface&MockObject $runs;

	/**
	 * Set up the stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->audits = $this->createMock(QualityAuditMapperInterface::class);
		$this->runs   = $this->createMock(QualityAuditRunMapperInterface::class);
	}//end setUp()

	/**
	 * An administrator gets the audit the id names.
	 *
	 * @return void
	 */
	public function testAnAdministratorGetsTheAudit(): void {
		$audit = new QualityAudit();
		$this->audits->expects($this->once())->method('find')->with(7)->willReturn($audit);

		$this->assertSame($audit, $this->lookup(admin: true)->audit(id: 7));
	}//end testAnAdministratorGetsTheAudit()

	/**
	 * An administrator gets the run the id names.
	 *
	 * @return void
	 */
	public function testAnAdministratorGetsTheRun(): void {
		$run = new QualityAuditRun();
		$this->runs->expects($this->once())->method('find')->with(9)->willReturn($run);

		$this->assertSame($run, $this->lookup(admin: true)->run(id: 9));
	}//end testAnAdministratorGetsTheRun()

	/**
	 * A caller who is not an administrator gets 403 with the given message, and nothing is looked up.
	 *
	 * @return void
	 */
	public function testANonAdministratorIsRefusedBeforeAnyLookup(): void {
		$this->audits->expects($this->never())->method('find');
		$this->runs->expects($this->never())->method('find');
		$lookup = $this->lookup(admin: false);

		foreach ([$lookup->audit(id: 7), $lookup->run(id: 9)] as $answer) {
			$this->assertInstanceOf(JSONResponse::class, $answer);
			$this->assertSame(403, $answer->getStatus());
			$this->assertSame(['error' => 'Admins only.'], $answer->getData());
		}
	}//end testANonAdministratorIsRefusedBeforeAnyLookup()

	/**
	 * An id that names no audit gets 404.
	 *
	 * @return void
	 */
	public function testAnUnknownAuditIsNotFound(): void {
		$this->audits->method('find')->willThrowException(new DoesNotExistException('none'));

		$answer = $this->lookup(admin: true)->audit(id: 7);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(404, $answer->getStatus());
		$this->assertSame(['error' => 'Quality audit not found'], $answer->getData());
	}//end testAnUnknownAuditIsNotFound()

	/**
	 * An id that names no run gets 404.
	 *
	 * @return void
	 */
	public function testAnUnknownRunIsNotFound(): void {
		$this->runs->method('find')->willThrowException(new DoesNotExistException('none'));

		$answer = $this->lookup(admin: true)->run(id: 9);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(404, $answer->getStatus());
		$this->assertSame(['error' => 'Quality audit run not found'], $answer->getData());
	}//end testAnUnknownRunIsNotFound()

	/**
	 * A lookup whose caller is, or is not, an administrator.
	 *
	 * @param bool $admin Whether the caller is an administrator.
	 *
	 * @return QualityAuditLookup
	 */
	private function lookup(bool $admin): QualityAuditLookup {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('caller');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->with('caller')->willReturn($admin);

		return new QualityAuditLookup(
			gate: new AdministratorOnlyGate(userSession: $session, groupManager: $groups),
			stores: new QualityAuditStores(audits: $this->audits, runs: $this->runs),
			forbidden: 'Admins only.'
		);
	}//end lookup()
}//end class
