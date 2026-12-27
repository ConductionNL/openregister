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
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;

/**
 * Deferred translation-sidecar projection under the forwarded actor.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class TranslationProjectionJob extends ActorForwardedJob {
	/**
	 * Wire the projection collaborators on top of the actor plumbing.
	 *
	 * @param ITimeFactory $time Time factory for the parent job class.
	 * @param ActorForwardingServices $actor The identity plumbing the parent job runs the work as.
	 * @param DeferredEntryObjectResolverInterface $resolver Stale-safe entry re-fetch.
	 * @param TranslationProjectionInterface        $projection The Core projection port (Kernel contract), bound by Core.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		ActorForwardingServices $actor,
		private readonly DeferredEntryObjectResolverInterface $resolver,
		private readonly TranslationProjectionInterface $projection,
	) {
		parent::__construct(
			time: $time,
			userSession: $actor->userSession,
			userManager: $actor->userManager,
			organisation: $actor->organisation,
			logger: $actor->logger,
			entryStore: $actor->entryStore
		);
	}//end __construct()

	/**
	 * Project every still-live entry's current state into the sidecar.
	 *
	 * Per-entry failures are logged and do not abort the chunk.
	 *
	 * @param DeferredListenerContext $context The captured dispatch-time context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	#[\Override]
	protected function runDeferred(DeferredListenerContext $context): void {
		foreach ($this->liveEntries(context: $context, resolver: $this->resolver) as $entry => $object) {
			$this->projectOne(entry: $entry, object: $object);
		}
	}//end runDeferred()

	/**
	 * Project one live object, logging a failure so the other entries still run.
	 *
	 * @param array<string, mixed> $entry The deferred entry.
	 * @param ObjectEntity $object The live object it names.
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
