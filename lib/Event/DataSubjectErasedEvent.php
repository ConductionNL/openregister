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

use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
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
	 * @param ErasureRequest       $request The erasure as requested: trimmed subject, type filter and mode.
	 * @param array<string, mixed> $summary The erasure summary (erased, held, withheld, failed).
	 */
	public function __construct(
		private readonly ErasureRequest $request,
		private readonly array $summary,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * The subject value that was erased.
	 *
	 * @return string The subject.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function getSubjectId(): string {
		return $this->request->subjectId;
	}//end getSubjectId()

	/**
	 * The entity type filter of the request.
	 *
	 * @return string|null The type, or null when the request had none.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function getType(): ?string {
		return $this->request->type;
	}//end getType()

	/**
	 * The erase mode the service carried out; it pseudonymises when the requested mode is unknown.
	 *
	 * @return string The mode.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function getEraseMode(): string {
		return (string)($this->summary['eraseMode'] ?? $this->request->eraseMode);
	}//end getEraseMode()

	/**
	 * The erasure summary.
	 *
	 * @return array<string, mixed> The summary buckets.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function getSummary(): array {
		return $this->summary;
	}//end getSummary()
}//end class
