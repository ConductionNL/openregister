<?php

/**
 * OpenRegister RetentionBlockRules
 *
 * The disposal rules that read a record's retention block alone: whether it is
 * nominated for destruction, live, due and free of a legal hold, and how an
 * action date moves on by an extension.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateInterval;
use DateTime;
use Exception;

/**
 * Disposal rules over a retention block; stateless.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class RetentionBlockRules {

	/**
	 * Why a destruction rule refused a record ({@see \OCA\OpenRegister\Service\RetentionService::destructionRefusalIn()}).
	 */
	public const REFUSAL_NOT_NOMINATED = 'not_nominated_for_destruction';
	public const REFUSAL_NOT_LIVE = 'record_not_live';
	public const REFUSAL_NOT_DUE = 'action_date_not_reached';

		/**
	 * The first rule on the retention decision itself that refuses destruction.
	 *
	 * @param array  $retention The object's retention block.
	 * @param string $today     Today, as Y-m-d.
	 *
	 * @return string|null REFUSAL_NOT_NOMINATED, REFUSAL_NOT_LIVE, REFUSAL_NOT_DUE, or null.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function destructionRefusal(array $retention, string $today): ?string {
		// Every spelling that means destroy. Matching only the English one
		// would make every pre-existing record invisible to this sweep, which
		// is the direction that keeps personal data past its lawful term.
		if (in_array(($retention['archiefnominatie'] ?? ''), Appraisal::DESTROY_ALIASES, true) === false) {
			return self::REFUSAL_NOT_NOMINATED;
		}

		return $this->dueAndLiveRefusal(retention: $retention, today: $today);
	}//end destructionRefusal()

		/**
	 * Whether a nominated record is not live or not due yet, whatever it is nominated for.
	 *
	 * @param array  $retention The object's retention block.
	 * @param string $today     Today, as Y-m-d.
	 *
	 * @return string|null REFUSAL_NOT_LIVE, REFUSAL_NOT_DUE, or null.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function dueAndLiveRefusal(array $retention, string $today): ?string {
		if ($this->isLive(retention: $retention) === false) {
			return self::REFUSAL_NOT_LIVE;
		}

		if ($this->actionDateHasPassed(retention: $retention, today: $today) === false) {
			return self::REFUSAL_NOT_DUE;
		}

		return null;
	}//end dueAndLiveRefusal()

		/**
	 * Is this record still live, for the purposes of a disposal sweep?
	 *
	 * 🔴 AN ABSENT RECORD STATE MEANS LIVE, AND SAYING OTHERWISE FINDS NOTHING.
	 * Nothing writes `archiefstatus` until something actually happens to a
	 * record, so the common case carries no state at all. Measured on a live
	 * instance: a dossiq case resolved through OpenRegister came back as
	 * `{"appraisal":"retain_permanently","retentionPeriod":"P10Y",`
	 * `"disposalDate":"2036-09-11T07:22:48+00:00","recordState":null,`
	 * `"basis":"record"}`, and `recordState` was null for every case measured.
	 *
	 * The previous comparison was `in_array($retention['archiefstatus'] ?? '',
	 * ACTIVE_ALIASES)`. `''` is in no alias list, so every record nothing had
	 * happened to yet was skipped. Reading the magic tables would have fixed
	 * where the sweep looks and still returned nothing for the ordinary case.
	 *
	 * Same reasoning as the Dutch aliases: being too strict here keeps personal
	 * data past its lawful term, and it does it in silence. An explicit
	 * `transferred` or `destroyed`, in any spelling, still excludes, and
	 * {@see validateNotImmutable()} still runs after this.
	 *
	 * This is the SWEEP's reading of the field only. It does not change what
	 * {@see \OCA\OpenRegister\Service\Archival\ArchivalDecisionResolver} emits:
	 * null is the honest answer there and consumers render it as a blank.
	 *
	 * @param array $retention The object's retention block.
	 *
	 * @return bool True when the record is live or has no recorded state yet.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function isLive(array $retention): bool {
		$state = ($retention['archiefstatus'] ?? null);

		if ($state === null || (is_string($state) === true && trim($state) === '')) {
			return true;
		}

		// Every spelling that means live.
		return in_array($state, RecordState::ACTIVE_ALIASES, true);
	}//end isLive()

		/**
	 * Whether the action date has passed and no legal hold is active.
	 *
	 * @param array  $retention The object's retention block.
	 * @param string $today     Today, as Y-m-d.
	 *
	 * @return bool True when due and not held.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function isDueAndNotHeld(array $retention, string $today): bool {
		if ($this->actionDateHasPassed(retention: $retention, today: $today) === false) {
			return false;
		}

		return ((($retention['legalHold'] ?? [])['active'] ?? false) === true) === false;
	}//end isDueAndNotHeld()

		/**
	 * Whether the archiefactiedatum is set and not after today.
	 *
	 * @param array  $retention The object's retention block.
	 * @param string $today     Today, as Y-m-d.
	 *
	 * @return bool True when the action date has been reached.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function actionDateHasPassed(array $retention, string $today): bool {
		$actiedatum = ($retention['archiefactiedatum'] ?? null);
		return ($actiedatum === null || $actiedatum > $today) === false;
	}//end actionDateHasPassed()

		/**
	 * Move the archiefactiedatum on by a period, remembering the original once.
	 *
	 * @param array $retention       The record's retention block, with an archiefactiedatum
	 * @param mixed $extensionPeriod ISO 8601 duration
	 *
	 * @return array The retention block with the extended date
	 *
	 * @throws Exception When the date or the period cannot be parsed
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function withExtendedActionDate(array $retention, mixed $extensionPeriod): array {
		$date = new DateTime($retention['archiefactiedatum']);
		$date->add(new DateInterval($extensionPeriod));

		// Keep the date as it was before the first extension, once: a later
		// extension must not overwrite the date the selectielijst produced.
		if (empty($retention['originalArchiefactiedatum']) === true) {
			$retention['originalArchiefactiedatum'] = $retention['archiefactiedatum'];
		}

		$retention['archiefactiedatum'] = $date->format('Y-m-d');

		return $retention;
	}//end withExtendedActionDate()
}//end class
