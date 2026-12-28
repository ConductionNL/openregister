<?php

/**
 * A data-subject erasure was carried out through the erase endpoint.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * Dispatched after a real (not dry-run) art-17 erasure, so a leaf app can erase
 * the data it keeps outside OpenRegister for the same subject.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */
class DataSubjectErasedEvent extends Event {

	/**
	 * Constructor.
	 *
	 * @param string               $subjectId The subject value that was erased (trimmed).
	 * @param string|null          $type      The entity type filter of the request, if any.
	 * @param string               $eraseMode The erase mode of the request.
	 * @param array<string, mixed> $summary   The erasure summary (erased, held, withheld, failed).
	 */
	public function __construct(
		private readonly string $subjectId,
		private readonly ?string $type,
		private readonly string $eraseMode,
		private readonly array $summary,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * The subject value that was erased.
	 *
	 * @return string The subject.
	 *
	 * @spec openspec/changes/dsar-erased-event/specs/gdpr-data-subject-rights/spec.md#requirement-a-carried-out-erasure-is-announced-to-other-apps
	 */
	public function getSubjectId(): string {
		return $this->subjectId;
	}//end getSubjectId()

	/**
	 * The entity type filter of the request.
	 *
	 * @return string|null The type, or null when the request had none.
	 *
	 * @spec openspec/changes/dsar-erased-event/specs/gdpr-data-subject-rights/spec.md#requirement-a-carried-out-erasure-is-announced-to-other-apps
	 */
	public function getType(): ?string {
		return $this->type;
	}//end getType()

	/**
	 * The erase mode of the request.
	 *
	 * @return string The mode.
	 *
	 * @spec openspec/changes/dsar-erased-event/specs/gdpr-data-subject-rights/spec.md#requirement-a-carried-out-erasure-is-announced-to-other-apps
	 */
	public function getEraseMode(): string {
		return $this->eraseMode;
	}//end getEraseMode()

	/**
	 * The erasure summary.
	 *
	 * @return array<string, mixed> The summary buckets.
	 *
	 * @spec openspec/changes/dsar-erased-event/specs/gdpr-data-subject-rights/spec.md#requirement-a-carried-out-erasure-is-announced-to-other-apps
	 */
	public function getSummary(): array {
		return $this->summary;
	}//end getSummary()
}//end class
