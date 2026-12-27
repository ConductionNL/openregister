<?php

/**
 * FormLinkNesting: shapes the linked-forms response of one object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Nests each linked submission under its form's row, and gives a submission
 * whose form has no form-level link a synthetic parent row, so every submission
 * has a home in the response. Moved out of FormLinkService, which reads the rows.
 *
 * @spec exclude ADR-019 Tier-2 integration link-service plumbing; the form-link contract is owned by the integration-forms capability.
 */
final class FormLinkNesting {

	/**
	 * The parent row synthesised for a submission whose form is not linked itself.
	 *
	 * @var array<string, mixed>
	 */
	private const SYNTHETIC_PARENT = [
		'id' => null,
		'objectUuid' => null,
		'registerId' => null,
		'schemaId' => null,
		'formId' => null,
		'formHash' => null,
		'submissionId' => null,
		'title' => null,
		'status' => null,
		'expiresAt' => null,
		'linkedBy' => null,
		'linkedAt' => null,
		'submissions' => [],
		'synthetic' => true,
	];

	/**
	 * Nest submission rows under their form row, synthesising a parent when the form itself is not linked.
	 *
	 * @param array<int, array<string, mixed>> $byForm      Form-level rows keyed by form id.
	 * @param list<array<string, mixed>>       $submissions Submission-level rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function nested(array $byForm, array $submissions): array {
		foreach ($submissions as $sub) {
			$formId = $sub['formId'];
			// Synthesize a minimal parent row so the submission has a home in the response
			// even when only the submission was explicitly linked.
			$byForm[$formId] ??= $this->syntheticParent(submission: $sub);
			$byForm[$formId]['submissions'][] = $sub;
		}

		return array_values($byForm);
	}//end nested()

	/**
	 * The parent row shown for a submission whose form has no form-level link.
	 *
	 * @param array<string, mixed> $submission The serialised submission link.
	 *
	 * @return array<string, mixed>
	 */
	private function syntheticParent(array $submission): array {
		return array_replace(
			self::SYNTHETIC_PARENT,
			[
				'objectUuid' => $submission['objectUuid'],
				'registerId' => $submission['registerId'],
				'schemaId' => $submission['schemaId'] ?? null,
				'formId' => $submission['formId'],
				'formHash' => $submission['formHash'] ?? null,
				'title' => $submission['title'] ?? null,
			]
		);
	}//end syntheticParent()
}//end class
