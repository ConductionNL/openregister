<?php

/**
 * OpenRegister AutoTransitionJob
 *
 * Actor-forwarded background job that applies an `async` automatic lifecycle
 * transition off-request, under the identity whose write decided it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTimeInterface;
use OCA\OpenRegister\BackgroundJob\Support\AutoTransitionRun;
use OCA\OpenRegister\BackgroundJob\Support\AutoTransitionServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\Lifecycle\CarriedLineage;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Applies a queued automatic transition, if the object has not moved on.
 *
 * DECIDE NOW, APPLY LATER IF NOTHING CHANGED. The move was decided at drain
 * time with the full four-key document. This job does NOT re-evaluate the
 * `autoWhen`, and cannot: `previous` does not fit in a job argument capped at
 * 4000 characters, and re-evaluating against a different `previous` would make
 * an async rule mean something other than the same rule written sync. Instead
 * it reconciles against current state, which is the at-least-once contract
 * `ActorForwardedJob` already documents: the move is applied only while the
 * stored version and `updated` stamp still match the decision. When they do
 * not, a newer write has made its own decision and this one is dropped.
 *
 * THE PASS TRAVELS WITH THE MOVE. The entry carries the hop count and the
 * states already visited, and the job resumes that lineage before applying, so
 * a loop cannot escape the cap by crossing into a background job — which is
 * exactly what a request-scoped counter, reset in every worker, would allow.
 *
 * IDENTITY. The forwarded run (Core's `ActorForwardedRunInterface` port, the
 * `ActorForwardedJob` plumbing) restores the captured user and refuses one that
 * no longer resolves. This job adds the disabled-account check locally, as
 * `FlowRunAsScope` does: an automatic move must never run as an account someone
 * has deliberately switched off. Moving the base class onto ADR-099's
 * `setVolatileActiveUser()` touches five other jobs and is a follow-up.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class AutoTransitionJob extends QueuedJob {

	/**
	 * Forwarded, taken from the constructor bundle.
	 *
	 * @var ActorForwardedRunInterface
	 */
	private readonly ActorForwardedRunInterface $forwarded;

	/**
	 * UserManager, taken from the constructor bundle.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Moves, taken from the constructor bundle.
	 *
	 * @var AutoTransitionServices
	 */
	private readonly AutoTransitionServices $moves;

	/**
	 * Wire the application collaborators.
	 *
	 * @param JobRuntime        $runtime The job runtime: scheduler clock and run log.
	 * @param AutoTransitionRun $run     The actor the transition runs as and the transition services.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		JobRuntime $runtime,
		AutoTransitionRun $run,
	) {
		$this->forwarded = $run->actor->forwarded;
		$this->userManager = $run->actor->userManager;
		$this->logger = $runtime->logger;
		$this->moves = $run->moves;
		parent::__construct(time: $runtime->time);
	}//end __construct()

	/**
	 * Run the job's entries as the actor captured with them.
	 *
	 * @param mixed $argument The job argument ListenerDeferralService wrote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$userId = DeferredListenerContext::fromJobArguments($argument)->getUserId();
		$this->forwarded->runForwarded(
			argument: $argument,
			job: self::class,
			work: fn (array $entries) => $this->runDeferred(entries: $entries, userId: $userId)
		);
	}//end run()

	/**
	 * Apply every entry whose object is unchanged since the decision.
	 *
	 * @param list<array<string, mixed>> $entries The restored deferred entries.
	 * @param string|null                $userId  The captured acting user id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function runDeferred(array $entries, ?string $userId): void {
		if ($this->actorIsUsable(userId: $userId) === false) {
			return;
		}

		foreach ($entries as $entry) {
			if ($this->isStillApplicable(entry: $entry) === true) {
				$this->applyEntry(entry: $entry);
			}
		}
	}//end runDeferred()

	/**
	 * Whether an entry's object still exists and is unchanged since the decision.
	 *
	 * @param array<string, mixed> $entry The restored deferred entry.
	 *
	 * @return bool True when the entry may be applied.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function isStillApplicable(array $entry): bool {
		$object = $this->moves->resolver->resolve(entry: $entry);

		return $object !== null && $this->isUnchanged(object: $object, entry: $entry) === true;
	}//end isStillApplicable()

	/**
	 * Whether the captured actor may still act.
	 *
	 * A uid of null is a session-less origin, which the forwarded run already
	 * runs without impersonation; there is no account to check. A uid that
	 * resolves to a DISABLED account is refused here: the base class does not
	 * check, and an automatic move must not run as an account someone switched
	 * off.
	 *
	 * @param string|null $userId The captured acting user id.
	 *
	 * @return bool True when the queued moves may be applied.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function actorIsUsable(?string $userId): bool {
		if ($userId === null) {
			return true;
		}

		$user = $this->userManager->get($userId);
		if ($user !== null && $user->isEnabled() === true) {
			return true;
		}

		$this->logUnusableActor(userId: $userId);
		return false;
	}//end actorIsUsable()

	/**
	 * Log that the queued moves are skipped because their user is gone or disabled.
	 *
	 * @param string $userId The captured acting user id.
	 *
	 * @return void
	 */
	private function logUnusableActor(string $userId): void {
		$this->logger->warning(
			message: '[AutoTransitionJob] The captured user is gone or disabled — queued automatic '
				. 'transitions skipped rather than applied under another identity',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
		);
	}//end logUnusableActor()

	/**
	 * Whether the object still stands as it did when the move was decided.
	 *
	 * @param ObjectEntity $object The object as stored now.
	 * @param array<string, mixed> $entry The queued entry.
	 *
	 * @return bool True when version and `updated` both still match.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function isUnchanged(ObjectEntity $object, array $entry): bool {
		if ($object->getVersion() !== ($entry['version'] ?? null)) {
			return false;
		}

		$updated = $object->getUpdated();
		$stored = null;
		if ($updated instanceof DateTimeInterface === true) {
			$stored = $updated->format(DATE_ATOM);
		}

		return $stored === ($entry['updated'] ?? null);
	}//end isUnchanged()

	/**
	 * Resume the entry's pass and apply its move through the engine.
	 *
	 * The move itself is not re-checked against the cap: it was counted when it
	 * was decided. What the resumed lineage bounds is what follows it, so a
	 * queued move applied at hop ten can chain no further.
	 *
	 * @param array<string, mixed> $entry The queued entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function applyEntry(array $entry): void {
		$uuid   = (string)($entry['uuid'] ?? '');
		$action = (string)($entry['action'] ?? '');
		if ($uuid === '' || $action === '') {
			return;
		}

		$this->moves->pass->resumeLineage(uuid: $uuid, lineage: self::lineageOf(entry: $entry));
		$this->attemptTransition(uuid: $uuid, action: $action);
	}//end applyEntry()

	/**
	 * The lineage an entry carried: its move count and the states it visited.
	 *
	 * @param array<string, mixed> $entry The deferred entry.
	 *
	 * @return CarriedLineage
	 */
	private static function lineageOf(array $entry): CarriedLineage {
		$visited       = ($entry['visited'] ?? []);
		$visitedStates = [];
		if (is_array($visited) === true) {
			$visitedStates = $visited;
		}

		return new CarriedLineage(moves: (int)($entry['moves'] ?? 0), visited: $visitedStates);
	}//end lineageOf()

	/**
	 * Apply one queued transition; a refusal is logged and does not abort the chunk.
	 *
	 * @param string $uuid   The object's UUID.
	 * @param string $action The transition action.
	 *
	 * @return void
	 */
	private function attemptTransition(string $uuid, string $action): void {
		try {
			$this->moves->engine->transition(objectId: $uuid, action: $action);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[AutoTransitionJob] A queued automatic transition was refused',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'action' => $action, 'error' => $e->getMessage()]
			);
		}
	}//end attemptTransition()
}//end class
