<?php

/**
 * DeferredProjectionAuditOriginTest — a write a deferred job makes names the act that deferred it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.openregister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ActorForwardedJob;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A job whose deferred work writes one audit row through the given mapper.
 */
class AuditWritingDeferredJob extends ActorForwardedJob {
	/** @var callable|null */
	public $work = null;

	protected function deferredEntryStore(): ?DeferredEntryStore {
		return null;
	}

	protected function runDeferred(DeferredListenerContext $context): void {
		if ($this->work !== null) {
			($this->work)($context);
		}
	}
}

/**
 * The audit row of a projection a background job writes, against the migrated table.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-the-cause-survives-deferred-work-req-rcn-002
 */
final class DeferredProjectionAuditOriginTest extends TestCase {
	private MigratedSqliteDatabase $database;
	private ?IUser $signedIn = null;

	protected function setUp(): void {
		parent::setUp();
		(new WriteCause())->reset();
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
	}

	protected function tearDown(): void {
		(new WriteCause())->reset();
		parent::tearDown();
	}

	/**
	 * A projection deferred by alice's import is audited as alice, cause `import`, with the run.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#scenario-a-projection-written-overnight-still-names-its-origin
	 */
	public function testAProjectionWrittenLaterNamesTheActorAndTheCauseOfTheSaveThatDeferredIt(): void {
		$this->runDeferredWrite(new DeferredListenerContext(
			userId: 'alice',
			orgUuid: null,
			entries: [['uuid' => 'case-a']],
			cause: new CauseFrame(cause: WriteCause::IMPORT, run: 'run-7'),
		));

		$rows = $this->rows();
		self::assertCount(1, $rows);
		self::assertSame(['case-a', 'alice', 'import', 'run-7'], [$rows[0]['object_uuid'], $rows[0]['user'], $rows[0]['cause'], $rows[0]['cause_run']]);
		self::assertNull($this->signedIn, 'the job restores the session it found');
	}

	/**
	 * Without a forwarded cause the same write reads as the person's own.
	 */
	public function testWithoutAForwardedCauseTheWriteIsThePersonsOwn(): void {
		$this->runDeferredWrite(new DeferredListenerContext(userId: 'alice', orgUuid: null, entries: [['uuid' => 'case-a']]));

		self::assertSame(['alice', WriteCause::PERSON, null], [$this->rows()[0]['user'], $this->rows()[0]['cause'], $this->rows()[0]['cause_run']]);
	}

	private function runDeferredWrite(DeferredListenerContext $context): void {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$alice->method('getDisplayName')->willReturn('Alice');
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'alice' ? $alice : null);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->signedIn);
		$session->method('setUser')->willReturnCallback(function (?IUser $user): void {
			$this->signedIn = $user;
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('cron');
		$mapper = new AuditTrailMapper($this->database->idbConnection(), new AuditTrailMapperServices($container, new NullLogger(), $session, $request));

		$job = new AuditWritingDeferredJob(
			time: $this->createMock(ITimeFactory::class),
			actor: new ActorForwardingServices(
				userSession: $session,
				userManager: $userManager,
				organisation: $this->createMock(OrganisationService::class),
				logger: new NullLogger(),
			),
		);
		$job->work = static function () use ($mapper): void {
			$mapper->recordRead(object: self::object(uuid: 'case-a'));
		};
		$run = (new \ReflectionClass($job))->getMethod('run');
		$run->invoke($job, $context->toJobArguments());
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function rows(): array {
		return $this->database->connection()->fetchAllAssociative('SELECT * FROM openregister_audit_trails ORDER BY id');
	}

	private static function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => 'A']);
		return $object;
	}
}
