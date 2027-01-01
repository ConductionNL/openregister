<?php

/**
 * DraftTrailRedaction — a removed draft's earlier audit values go with it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * Redacts every value a removed draft left in the audit trail.
 *
 * A draft is removed for good and no tombstone of unsent input is kept, but
 * its saves wrote create and update entries holding what was typed. This
 * takes those values out through the archival anonymisation primitive: every
 * property of every stored diff of the draft is replaced by the redaction
 * marker, one `archival.anonymise` entry records the act and the chain is
 * re-sealed (openregister#4708). Property names, moments and actors stay.
 *
 * Run before the `draft.removed` entry is written, so that entry's own facts
 * are not redacted with the rest. A failure never brings the draft back: it is
 * logged without any value and the removal goes on.
 *
 * The redaction itself is ObjectTrailRedaction's, with nothing kept.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-removed-draft-leaves-no-values-in-the-audit-trail
 */
class DraftTrailRedaction extends ObjectTrailRedaction {

	/**
	 * The profile and decision the act entry names.
	 *
	 * @var string
	 */
	public const PROFILE = 'draft.removed';

	/**
	 * Redact the removed draft's values from its audit entries.
	 *
	 * @param ObjectEntity $draft The draft, read before it was removed.
	 * @param string|null  $job   The job removing it, or null when a user (or nobody) does.
	 *
	 * @return bool True when the trail holds none of its values any more (also when it held none).
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-removed-draft-leaves-no-values-in-the-audit-trail
	 */
	public function redact(ObjectEntity $draft, ?string $job = null): bool {
		try {
			$this->redactTrail(object: $draft, redaction: new TrailRedactionRequest(profile: self::PROFILE, job: $job));

			return true;
		} catch (Throwable $e) {
			// Identifiers only: the values are what is being removed.
			$this->logger->error(
				message: '[DraftTrailRedaction] A draft was removed and its audit values could not be redacted',
				context: ['uuid' => (string)($draft->getUuid() ?? ''), 'error' => $e::class]
			);

			return false;
		}//end try

	}//end redact()
}//end class
