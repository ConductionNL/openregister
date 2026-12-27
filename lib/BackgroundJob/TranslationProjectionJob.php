<?php

/**
 * OpenRegister TranslationProjectionJob
 *
 * Actor-forwarded background job carrying the deferred work of
 * TranslationProjectionListener (created/updated/transitioned events): keeps
 * the `openregister_translations` sidecar in sync with the JSONB property
 * data. Runs under the forwarded actor so
 * TranslationProjectionService::project()'s translator attribution records
 * the user who actually made the change, not null/System.
 *
 * Idempotent: project() reconciles a desired set (upsert + prune) against
 * the CURRENT object state, so re-runs and out-of-order chunks converge.
 * Entries whose object is gone or soft-deleted are stale no-ops.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Deferred translation-sidecar projection under the forwarded actor.
 *
 * The actor forwarding (restoring entries stored aside, impersonating the
 * captured user, the captured write cause) runs through Core's
 * ActorForwardedRunInterface port.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class TranslationProjectionJob extends QueuedJob {
	/**
	 * Forwarded, taken from the constructor bundle.
	 *
	 * @var ActorForwardedRunInterface
	 */
	private readonly ActorForwardedRunInterface $forwarded;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Resolver, taken from the constructor bundle.
	 *
	 * @var DeferredEntryObjectResolverInterface
	 */
	private readonly DeferredEntryObjectResolverInterface $resolver;

	/**
	 * Wire the projection collaborators.
	 *
	 * @param DeferredEntryJobServices       $services   The job runtime and the actor-forwarded entry replay.
	 * @param TranslationProjectionInterface $projection The Core projection port (Kernel contract), bound by Core.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		DeferredEntryJobServices $services,
		private readonly TranslationProjectionInterface $projection,
	) {
		$this->forwarded = $services->entries->forwarded;
		$this->logger = $services->runtime->logger;
		$this->resolver = $services->entries->resolver;
		parent::__construct(time: $services->runtime->time);
	}//end __construct()

	/**
	 * Run the job's entries as the actor captured with them.
	 *
	 * @param mixed $argument The job argument ListenerDeferralService wrote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$this->forwarded->runForwarded(
			argument: $argument,
			job: self::class,
			work: fn (array $entries) => $this->runDeferred(entries: $entries)
		);
	}//end run()

	/**
	 * Project every still-live entry's current state into the sidecar.
	 *
	 * Per-entry failures are logged and do not abort the chunk.
	 *
	 * @param list<array<string, mixed>> $entries The restored deferred entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function runDeferred(array $entries): void {
		foreach ($entries as $entry) {
			$object = $this->resolver->resolve(entry: $entry);
			if ($object !== null) {
				$this->projectOne(entry: $entry, object: $object);
			}
		}
	}//end runDeferred()

	/**
	 * Project one live object, logging a failure so the other entries still run.
	 *
	 * @param array<string, mixed> $entry  The deferred entry.
	 * @param ObjectEntity         $object The live object it names.
	 *
	 * @return void
	 */
	private function projectOne(array $entry, ObjectEntity $object): void {
		try {
			$this->projection->project($object);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[TranslationProjectionJob] Projection failed for entry',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'uuid' => ($entry['uuid'] ?? null),
					'error' => $e->getMessage(),
				]
			);
		}
	}//end projectOne()
}//end class
