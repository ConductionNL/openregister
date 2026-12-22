<?php

/**
 * OpenRegister timeline entry update
 *
 * An update to a timeline entry: its pin, its follow-up and its withdrawal, the withdrawal refused before anything else is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\Timeline\EntryPin;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;

/**
 * Applies a PUT on a timeline entry for the timeline entries controller.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TimelineEntryUpdate {
	/**
	 * Constructor.
	 *
	 * @param TimelineEntryService $entries The record.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function __construct(
		private readonly TimelineEntryService $entries,
	) {
	}//end __construct()

	/**
	 * Apply the pin, follow-up and withdrawal a request asks for.
	 *
	 * @param ObjectEntity                                              $object The object.
	 * @param array{entry: TimelineEntry, data: array<string, mixed>} $change The entry and the request data.
	 *
	 * @return TimelineEntry The entry as it now stands.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function apply(ObjectEntity $object, array $change): TimelineEntry {
		$withdrawal = self::withdrawalReason(data: $change['data']);
		if ($withdrawal !== null) {
			// Refuse before the pin or follow-up is written, so a refused withdrawal changes nothing.
			$this->entries->assertMayWithdraw(object: $object, reason: $withdrawal);
		}

		$entry = $this->applyPinAndFollowUp(object: $object, change: $change);

		if ($withdrawal !== null) {
			$entry = $this->entries->withdraw(object: $object, entry: $entry, reason: $withdrawal);
		}

		return $entry;
	}//end apply()

	/**
	 * Pin or unpin, then close the follow-up, as the request asks.
	 *
	 * @param ObjectEntity                                              $object The object.
	 * @param array{entry: TimelineEntry, data: array<string, mixed>} $change The entry and the request data.
	 *
	 * @return TimelineEntry The entry.
	 */
	private function applyPinAndFollowUp(ObjectEntity $object, array $change): TimelineEntry {
		$entry = $change['entry'];
		$data = $change['data'];
		if (array_key_exists('pinned', $data) === true) {
			$entry = $this->entries->pin(
				object: $object,
				pin: new EntryPin(entry: $entry, pinned: ($data['pinned'] !== false && $data['pinned'] !== 'false'))
			);
		}

		if (($data['followUp'] ?? null) === 'done') {
			$entry = $this->entries->closeFollowUp(entryObject: $object, entry: $entry);
		}

		return $entry;
	}//end applyPinAndFollowUp()

	/**
	 * The withdrawal reason a request carries: null when it does not withdraw, '' when it gives no reason.
	 *
	 * @param array<string, mixed> $data The request data.
	 *
	 * @return string|null The reason.
	 */
	private static function withdrawalReason(array $data): ?string {
		if (array_key_exists('withdrawn', $data) === false) {
			return null;
		}

		$reason = null;
		if (is_array($data['withdrawn']) === true) {
			$reason = ($data['withdrawn']['reason'] ?? null);
		}

		if (is_string($reason) === false) {
			return '';
		}

		return $reason;
	}//end withdrawalReason()
}//end class
