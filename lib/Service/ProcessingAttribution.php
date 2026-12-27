<?php

/**
 * The processing activity a read is attributed to.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;

/**
 * Resolves the activity a read is logged against, or the organisation's flagged fallback activity.
 *
 * Split from ProcessingLogService. The configuration's `attribution` map names
 * an activity per action (or a `default`); a draft, retired, archived or
 * missing activity falls back to the seeded `niet-geclassificeerde-verwerking`
 * activity, which is created on first use, so nothing on an opted-in schema
 * is silently unlogged.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
final class ProcessingAttribution {

	/**
	 * Constructor.
	 *
	 * @param VerwerkingsactiviteitMapperInterface $vrwMapper Activity resolver + fallback seed.
	 */
	public function __construct(private readonly VerwerkingsactiviteitMapperInterface $vrwMapper) {
	}//end __construct()

	/**
	 * Resolve the attributed activity uuid for the run's action, falling back
	 * to the seeded flagged fallback activity of the anchor's organisation when nothing resolves.
	 *
	 * @param ReadCaptureRun $run The capture: its configuration, action and anchor.
	 *
	 * @return string Resolved (or fallback) activity uuid.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function activityUuid(ReadCaptureRun $run): string {
		$attribution = $this->asArray(value: ($run->config['attribution'] ?? null));
		$reference = ($attribution[$run->read->action] ?? $attribution['default'] ?? null);

		if (is_string($reference) === true && $reference !== '') {
			$resolved = $this->vrwMapper->resolveReference(reference: $reference);
			// A draft/retired/non-existent target falls through to fallback.
			if ($resolved !== null && $this->isAttributable(activity: $resolved) === true) {
				return (string)$resolved->getUuid();
			}
		}

		return $this->fallbackActivityUuid(organisationId: (string)$run->anchor->getOrganisation());
	}//end activityUuid()

	/**
	 * Whether an activity may receive new attribution.
	 *
	 * `retired`/`archived` activities remain resolvable for history but
	 * MUST NOT accept new processing — they fall back instead.
	 *
	 * @param Verwerkingsactiviteit $activity Candidate activity.
	 *
	 * @return bool
	 */
	private function isAttributable(Verwerkingsactiviteit $activity): bool {
		$status = (string)$activity->getStatus();
		return in_array($status, ['retired', 'archived'], true) === false;
	}//end isAttributable()

	/**
	 * Find-or-create the per-organisation flagged fallback activity.
	 *
	 * @param string $organisationId Tenant scope.
	 *
	 * @return string Fallback activity uuid.
	 */
	private function fallbackActivityUuid(string $organisationId): string {
		$existing = $this->vrwMapper->findByCode(code: ProcessingLogService::FALLBACK_CODE);
		if ($existing !== null) {
			return (string)$existing->getUuid();
		}

		$activity = new Verwerkingsactiviteit();
		$activity->setCode(ProcessingLogService::FALLBACK_CODE);
		$activity->setName('Niet-geclassificeerde verwerking');
		$activity->setPurpose('Catch-all for processing whose activity attribution did not resolve (AVG accountability gap marker).');
		// Bugfix (verwerkingsregister-i18n): the old call, setRechtsgrond('public-task'), used a
		// hyphenated value that was never a member of RECHTSGROND_VOCABULARY (which required the
		// underscored 'publieke_taak') — the seeded fallback activity's legal basis has been
		// silently invalid since this was written. Corrected to the valid renamed value.
		$activity->setLegalBasis('public_task');
		if ($organisationId !== '') {
			$activity->setOrganisationId($organisationId);
		}

		return (string)$this->vrwMapper->insert(entity: $activity)->getUuid();
	}//end fallbackActivityUuid()

	/**
	 * Coerce a value to an array, returning an empty array when it is not one.
	 *
	 * @param mixed $value Candidate value.
	 *
	 * @return array<array-key, mixed>
	 */
	private function asArray($value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end asArray()
}//end class
