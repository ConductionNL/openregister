<?php

/**
 * ObjectTextExtractionChunkJobIdentityTest
 *
 * Under which identity a text-extraction chunk reads its objects: none, as
 * the system, whoever the chunk's captured actor is (openregister#17389).
 *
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

use OCA\OpenRegister\BackgroundJob\ActorForwardedJob;
use OCA\OpenRegister\BackgroundJob\ObjectTextExtractionChunkJob;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A chunk captured under one flow's actor still reads every object as the system, and gives the session back afterwards.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
#[CoversClass(ObjectTextExtractionChunkJob::class)]
#[UsesClass(ActorForwardingServices::class)]
#[UsesClass(DeferredListenerContext::class)]
#[UsesClass(SystemOperationContext::class)]
#[UsesClass(ActorForwardedJob::class)]
#[UsesClass(DeferredEntryStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\BackgroundJob\Support\OrganisationDriftLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
final class ObjectTextExtractionChunkJobIdentityTest extends TestCase {

	/**
	 * The session user during each extraction, by object id.
	 *
	 * @var array<int, string|null>
	 */
	private array $userDuring = [];

	/**
	 * Whether the system-operation scope was active during each extraction, by object id.
	 *
	 * @var array<int, bool>
	 */
	private array $systemDuring = [];

	/**
	 * The user the session holds right now.
	 *
	 * @var IUser|null
	 */
	private ?IUser $sessionUser = null;

	/**
	 * A user with this id.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	/**
	 * A job whose session keeps the user it is given, and whose extractor records the identity it runs under.
	 *
	 * @param array<int, int> $failing Ids for which extraction throws.
	 *
	 * @return ObjectTextExtractionChunkJob
	 */
	private function job(array $failing = []): ObjectTextExtractionChunkJob {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->sessionUser);
		$session->method('setUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->sessionUser = $user;
			}
		);

		$userA = $this->user(uid: 'a');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'a' ? $userA : null);

		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$extractor->method('extractObject')->willReturnCallback(
			function (int $objectId, bool $forceReExtract = false) use ($failing): void {
				$this->userDuring[$objectId]   = $this->sessionUser?->getUID();
				$this->systemDuring[$objectId] = (new SystemOperationContext())->isActive();
				if (in_array($objectId, $failing, true) === true) {
					throw new RuntimeException('extraction failed');
				}
			}
		);

		return new ObjectTextExtractionChunkJob(
			time: $this->createMock(ITimeFactory::class),
			actor: new ActorForwardingServices(
				users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $session, manager: $users),
				organisation: $this->createMock(OrganisationServiceInterface::class),
				logger: new NullLogger()
			),
			config: $this->createMock(IAppConfig::class),
			textExtractor: $extractor,
		);
	}//end job()

	/**
	 * Run the job on a chunk captured under user `a`, as cron would.
	 *
	 * @param ObjectTextExtractionChunkJob     $job     The job.
	 * @param array<int, array<string, mixed>> $entries The chunk.
	 *
	 * @return void
	 */
	private function runCapturedUnderA(ObjectTextExtractionChunkJob $job, array $entries): void {
		$argument = (new DeferredListenerContext(userId: 'a', orgUuid: null, entries: $entries))->toJobArguments();
		$method   = (new \ReflectionClass(objectOrClass: $job))->getMethod('run');
		$method->invoke($job, $argument);
	}//end runCapturedUnderA()

	/**
	 * Every object of a chunk captured under user `a` is read with no user, as the system.
	 *
	 * Objects flow B wrote under user `b` sit in the same chunk; read as `a`
	 * they were skipped. Read as the system, every one of them is extracted.
	 *
	 * @return void
	 */
	public function testEveryObjectIsReadAsTheSystemWhoeverTheCapturedActorIs(): void {
		$this->runCapturedUnderA(job: $this->job(), entries: [['id' => 1], ['id' => 2], ['id' => 3]]);

		$this->assertSame([1 => null, 2 => null, 3 => null], $this->userDuring);
		$this->assertSame([1 => true, 2 => true, 3 => true], $this->systemDuring);
	}//end testEveryObjectIsReadAsTheSystemWhoeverTheCapturedActorIs()

	/**
	 * After the chunk the session holds the user it held before, and the system scope is closed.
	 *
	 * @return void
	 */
	public function testTheSessionAndScopeAreRestoredAfterTheChunk(): void {
		$cronUser          = $this->user(uid: 'cron');
		$this->sessionUser = $cronUser;

		$this->runCapturedUnderA(job: $this->job(failing: [2]), entries: [['id' => 1], ['id' => 2], ['id' => 3]]);

		$this->assertSame($cronUser, $this->sessionUser);
		$this->assertFalse((new SystemOperationContext())->isActive());
		$this->assertSame([1, 2, 3], array_keys($this->userDuring));
	}//end testTheSessionAndScopeAreRestoredAfterTheChunk()
}//end class
