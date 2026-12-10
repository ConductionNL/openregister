<?php

/**
 * DraftTrailRedactionListener — a removed draft's audit values go with it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Service\Archival\DraftTrailRedaction;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Registered on the delete of a draft only: redacts what its saves left in the audit trail.
 *
 * The delete path dispatches the draft's delete before it writes the one
 * `draft.removed` entry, so that entry keeps its facts (openregister#4708).
 *
 * @template-implements IEventListener<ObjectDeletedEvent>
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-removed-draft-leaves-no-values-in-the-audit-trail
 */
final class DraftTrailRedactionListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param DraftTrailRedaction $redaction The redaction.
	 */
	public function __construct(
		private readonly DraftTrailRedaction $redaction,
	) {
	}//end __construct()

	/**
	 * Redact the removed draft's audit values; a soft delete keeps them.
	 *
	 * @param Event $event The draft's delete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-removed-draft-leaves-no-values-in-the-audit-trail
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectDeletedEvent) === false || $event->isSoft() === true) {
			return;
		}

		$this->redaction->redact(draft: $event->getObject());
	}//end handle()
}//end class
