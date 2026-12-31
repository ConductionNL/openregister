<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\QualityAuditActions;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Service\Quality\QualityAuditRefusedException;
use OCA\OpenRegister\Service\Quality\QualityAuditService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Pins what QualityAuditActions answers: 201 for a new declaration and 200 for
 * a changed one, 400 with the faults for a refused one, and 201 with the run
 * for an audit run now, each done as the acting user (or no user).
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\QualityAuditRefusedException::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\QualityAuditActions::class)]
final class QualityAuditActionsTest extends TestCase {

	private QualityAuditService&MockObject $service;

	private IUserSession&MockObject $userSession;

	private QualityAuditActions $actions;

	protected function setUp(): void {
		$this->service     = $this->createMock(QualityAuditService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->actions     = new QualityAuditActions(service: $this->service, userSession: $this->userSession);
	}

	private function actingAs(?string $uid): void {
		if ($uid === null) {
			$this->userSession->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}

	private function auditSerialisingTo(array $data): QualityAudit&MockObject {
		$audit = $this->createMock(QualityAudit::class);
		$audit->method('jsonSerialize')->willReturn($data);
		return $audit;
	}

	public function testANewDeclarationIsSavedAsTheActingUserAndAnswered201(): void {
		$this->actingAs(uid: 'alice');
		$input = ['name' => 'Complete addresses', 'tolerance' => 5];
		$saved = $this->auditSerialisingTo(data: ['id' => 7, 'name' => 'Complete addresses']);

		$this->service->expects($this->once())
			->method('save')
			->with($input, null, 'alice')
			->willReturn($saved);

		$response = $this->actions->save(input: $input, existing: null);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['id' => 7, 'name' => 'Complete addresses'], $response->getData());
	}

	public function testAChangedDeclarationIsAnswered200(): void {
		$this->actingAs(uid: 'bob');
		$existing = $this->createMock(QualityAudit::class);
		$saved    = $this->auditSerialisingTo(data: ['id' => 3, 'tolerance' => 10]);

		$this->service->expects($this->once())
			->method('save')
			->with(['tolerance' => 10], $existing, 'bob')
			->willReturn($saved);

		$response = $this->actions->save(input: ['tolerance' => 10], existing: $existing);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['id' => 3, 'tolerance' => 10], $response->getData());
	}

	public function testWithoutAnActingUserTheDeclarationIsSavedWithoutAnActor(): void {
		$this->actingAs(uid: null);

		$this->service->expects($this->once())
			->method('save')
			->with([], null, null)
			->willReturn($this->auditSerialisingTo(data: []));

		$this->assertSame(201, $this->actions->save(input: [], existing: null)->getStatus());
	}

	public function testARefusedDeclarationIsAnswered400WithItsFaults(): void {
		$this->actingAs(uid: 'alice');
		$faults = ['The population names no schema.', 'The tolerance is not a percentage.'];

		$this->service->method('save')->willThrowException(new QualityAuditRefusedException(faults: $faults));

		$response = $this->actions->save(input: ['tolerance' => 'x'], existing: null);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			[
				'error'  => 'The quality audit cannot be saved: The population names no schema. The tolerance is not a percentage.',
				'faults' => $faults,
			],
			$response->getData()
		);
	}

	public function testARunNowIsStartedByTheActingUserAndAnswered201WithTheRun(): void {
		$this->actingAs(uid: 'carol');
		$audit = $this->createMock(QualityAudit::class);
		$run   = $this->createMock(QualityAuditRun::class);
		$run->method('jsonSerialize')->willReturn(['id' => 11, 'failed' => 2]);
		$before = new DateTimeImmutable();

		$this->service->expects($this->once())
			->method('run')
			->with(
				$audit,
				'carol',
				$this->callback(static fn (DateTimeImmutable $now): bool => $now >= $before && $now <= new DateTimeImmutable())
			)
			->willReturn($run);

		$response = $this->actions->runNow(audit: $audit);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['id' => 11, 'failed' => 2], $response->getData());
	}

	public function testARunNowWithoutAnActingUserIsStartedByAnEmptyName(): void {
		$this->actingAs(uid: null);
		$run = $this->createMock(QualityAuditRun::class);
		$run->method('jsonSerialize')->willReturn([]);

		$this->service->expects($this->once())
			->method('run')
			->with($this->anything(), '', $this->isInstanceOf(DateTimeImmutable::class))
			->willReturn($run);

		$this->assertSame(201, $this->actions->runNow(audit: $this->createMock(QualityAudit::class))->getStatus());
	}
}
