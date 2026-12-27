<?php

/**
 * What carrying out a review answer led to, as the destruction list records it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

/**
 * The outcome of an answer that was carried out: the transfer list the entry
 * was handed to, if any, and the link conflicts an acknowledged destroy
 * overrides. {@see DestructionReviewService::recordAnswer()} records both on
 * the decision.
 *
 * @spec openspec/specs/retention-management/spec.md
 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
 */
final readonly class AnswerOutcome {

	/**
	 * Bundle the outcome.
	 *
	 * @param string|null                      $transferRef         The transfer list the entry was handed to, if any.
	 * @param array<int, array<string, mixed>> $overriddenConflicts The link conflicts an acknowledged destroy overrides.
	 */
	public function __construct(
		public ?string $transferRef = null,
		public array $overriddenConflicts = [],
	) {
	}//end __construct()
}//end class
