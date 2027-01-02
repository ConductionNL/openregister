<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\BackgroundJob
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\SourceRecordRecomputeJob;
use OCA\OpenRegister\BackgroundJob\ForwardedJobRunner;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\Merge\MasterRecomputeService;
use OCA\OpenRegister\Service\Object\ObjectValidatorInterface;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\ObjectWriteChecks;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins which masters the deferred source-record recompute reaches, and as whom.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class SourceRecordRecomputeJobTest extends TestCase {

	/**
	 * Every entry with a master uuid is recomputed once; an empty or missing uuid is skipped.
	 *
	 * @return void
	 */
	public function testRecomputesEachNamedMasterAndSkipsBlankOnes(): void {
		$recompute = $this->createMock(ObjectWriterInterface::class);
		$seen = [];
		$recompute->method('recomputeMaster')->willReturnCallback(
			function (string $objectUuid) use (&$seen): void {
				$seen[] = $objectUuid;
			}
		);

		$job = new SourceRecordRecomputeJob(
			time: $this->createMock(ITimeFactory::class),
			forwarded: new ForwardedJobRunner(
				time: $this->createMock(ITimeFactory::class),
				actor: new ActorForwardingServices(
					users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $this->createMock(IUserSession::class), manager: $this->createMock(IUserManager::class)),
					organisation: $this->createMock(OrganisationServiceInterface::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			),
			recompute: $recompute
		);

		$argument = (new DeferredListenerContext(
			userId: null,
			orgUuid: null,
			entries: [['masterUuid' => 'm-1'], ['masterUuid' => ''], ['other' => 'x'], ['masterUuid' => 'm-2']]
		))->toJobArguments();

		$method = (new \ReflectionClass($job))->getMethod('run');
		$method->invoke($job, $argument);

		$this->assertSame(['m-1', 'm-2'], $seen);
	}//end testRecomputesEachNamedMasterAndSkipsBlankOnes()

	/**
	 * The recompute runs as the actor captured at defer time, and the worker's
	 * own (empty) session is restored afterwards.
	 *
	 * @return void
	 */
	public function testRecomputeRunsAsTheForwardedActorAndRestoresTheSession(): void {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');

		$current = null;
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(
			function () use (&$current): ?IUser {
				return $current;
			}
		);
		$session->method('setUser')->willReturnCallback(
			function (?IUser $user) use (&$current): void {
				$current = $user;
			}
		);

		$users = $this->createMock(IUserManager::class);
		$users->expects($this->once())->method('get')->with('alice')->willReturn($alice);

		$actorDuringRecompute = [];
		$recompute = $this->createMock(ObjectWriterInterface::class);
		$recompute->expects($this->exactly(2))->method('recomputeMaster')->willReturnCallback(
			function (string $objectUuid) use (&$current, &$actorDuringRecompute): void {
				$actorDuringRecompute[$objectUuid] = $current?->getUID();
			}
		);

		$this->runJob(
			job: $this->job(recompute: $recompute, session: $session, users: $users),
			userId: 'alice',
			entries: [['masterUuid' => 'm-1'], ['masterUuid' => 'm-2']]
		);

		$this->assertSame(['m-1' => 'alice', 'm-2' => 'alice'], $actorDuringRecompute);
		$this->assertNull($current);
	}//end testRecomputeRunsAsTheForwardedActorAndRestoresTheSession()

	/**
	 * An actor who no longer exists recomputes nothing: the work is not
	 * silently run under the cron worker's identity instead.
	 *
	 * @return void
	 */
	public function testAVanishedActorRecomputesNothing(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('gone-user')->willReturn(null);

		$recompute = $this->createMock(ObjectWriterInterface::class);
		$recompute->expects($this->never())->method('recomputeMaster');

		$this->runJob(
			job: $this->job(recompute: $recompute, users: $users),
			userId: 'gone-user',
			entries: [['masterUuid' => 'm-1']]
		);
	}//end testAVanishedActorRecomputesNothing()

	/**
	 * A master that no longer resolves is a stale no-op and does not stop the
	 * chunk: only the master that still exists is re-saved.
	 *
	 * @return void
	 */
	public function testAStaleMasterIsANoOpAndTheNextMasterIsStillRecomputed(): void {
		$live = new ObjectEntity();
		$live->setUuid('m-live');
		$live->setRegister('7');
		$live->setSchema('9');
		$live->setObject(['name' => 'Golden']);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->exactly(2))->method('find')->willReturnCallback(
			static function (int|string $id) use ($live): ?ObjectEntity {
				if ($id === 'm-live') {
					return $live;
				}

				return null;
			}
		);

		$saved = [];
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object) use (&$saved): ObjectEntity {
				$saved[] = $object->getUuid();
				return $object;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->runJob(
			job: $this->job(
				recompute: new ObjectWrites(
mapper: $this->createMock(MagicObjectWriterInterface::class),
saver: $this->createMock(SaveObjectWriterInterface::class),
checks: new ObjectWriteChecks(validator: $this->createMock(ObjectValidatorInterface::class)),
runState: new ObjectWriteRunState(runLocks: $this->createMock(RunLockReleaseInterface::class), masters: new MasterRecomputeService(objectService: $objects, logger: $logger))
)
			),
			userId: null,
			entries: [['masterUuid' => 'm-gone'], ['masterUuid' => 'm-live']]
		);

		$this->assertSame(['m-live'], $saved);
	}//end testAStaleMasterIsANoOpAndTheNextMasterIsStillRecomputed()

	/**
	 * Build the job over the given collaborators.
	 *
	 * @param ObjectWriterInterface    $recompute The Core object writes, for the recompute.
	 * @param IUserSession|null        $session   The session, a bare mock when null.
	 * @param IUserManager|null        $users     The user manager, a bare mock when null.
	 *
	 * @return SourceRecordRecomputeJob
	 */
	private function job(
		ObjectWriterInterface $recompute,
		?IUserSession $session=null,
		?IUserManager $users=null
	): SourceRecordRecomputeJob {
		return new SourceRecordRecomputeJob(
			time: $this->createMock(ITimeFactory::class),
			forwarded: new ForwardedJobRunner(
				time: $this->createMock(ITimeFactory::class),
				actor: new ActorForwardingServices(
					users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $session ?? $this->createMock(IUserSession::class), manager: $users ?? $this->createMock(IUserManager::class)),
					organisation: $this->createMock(OrganisationServiceInterface::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			),
			recompute: $recompute
		);
	}//end job()

	/**
	 * Run the job the way the job list does, with a captured context.
	 *
	 * @param SourceRecordRecomputeJob         $job     The job.
	 * @param string|null                      $userId  The captured actor.
	 * @param array<int, array<string, mixed>> $entries The buffered entries.
	 *
	 * @return void
	 */
	private function runJob(SourceRecordRecomputeJob $job, ?string $userId, array $entries): void {
		$argument = (new DeferredListenerContext(userId: $userId, orgUuid: null, entries: $entries))->toJobArguments();
		(new \ReflectionClass($job))->getMethod('run')->invoke($job, $argument);
	}//end runJob()
}//end class
