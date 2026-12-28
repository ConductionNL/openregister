<?php

/**
 * OpenRegister ContextChatEntrySync
 *
 * Brings Context Chat in line with one deferred entry: submit the object as it is now, or remove a gone one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-entries-must-carry-every-value-that-cannot-be-re-fetched-at-job-time
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\ContextChat\Listener\ContextChatSubmissionListenerInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;

/**
 * Submits a deferred entry's current object to Context Chat, or removes it when it is gone.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-entries-must-carry-every-value-that-cannot-be-re-fetched-at-job-time
 */
final class ContextChatEntrySync {

	/**
	 * Constructor.
	 *
	 * @param DeferredEntryObjectResolverInterface   $resolver   Re-reads the entry's object; null when gone or soft-deleted.
	 * @param ContextChatSubmissionListenerInterface $submission The submit and remove logic the listener runs inline.
	 */
	public function __construct(
		private readonly DeferredEntryObjectResolverInterface $resolver,
		private readonly ContextChatSubmissionListenerInterface $submission,
	) {
	}//end __construct()

	/**
	 * Submit the entry's object as it is now, or remove it from Context Chat when it is gone.
	 *
	 * @param array<string, mixed> $entry The deferred entry.
	 * @param string               $uuid  The entry's object uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-entries-must-carry-every-value-that-cannot-be-re-fetched-at-job-time
	 */
	public function sync(array $entry, string $uuid): void {
		$object = $this->resolver->resolve(entry: ['uuid' => $uuid]);
		if ($object !== null) {
			$this->submission->submitIfEligible(object: $object);
			return;
		}

		// Gone: the uuid and the schema it was on are all the removal needs.
		$gone = new ObjectEntity();
		$gone->setUuid($uuid);
		$gone->setSchema((string)($entry['schemaId'] ?? ''));
		$this->submission->remove(object: $gone);
	}//end sync()
}//end class
