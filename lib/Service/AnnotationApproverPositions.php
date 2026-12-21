<?php

/**
 * AnnotationApproverPositions
 *
 * Compiles a declared approval chain's `approvers` tiers into the ordered
 * positions of its approval template.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/approval-workflow/spec.md#req-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Task\ApprovalPositionForm;

/**
 * The ordered positions of an approval template, one per usable approver tier.
 *
 * @spec openspec/specs/approval-workflow/spec.md#req-006
 */
final class AnnotationApproverPositions {
	/**
	 * Build the compiler for one schema's chain.
	 *
	 * @param int $schemaId The owning schema id, the subject of a position's form.
	 */
	public function __construct(
		private readonly int $schemaId,
	) {
	}//end __construct()

	/**
	 * One ordered position per usable `approvers` entry.
	 *
	 * @param array<int, mixed> $approvers The declared approver tiers.
	 *
	 * @return array<int, array<string, mixed>> The ordered positions.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
	 */
	public function compile(array $approvers): array {
		$positions = [];
		foreach ($approvers as $tier) {
			$position = $this->position(tier: $tier, order: (count($positions) + 1));
			if ($position !== null) {
				$positions[] = $position;
			}
		}

		return $positions;
	}//end compile()

	/**
	 * One position from a declared approver tier.
	 *
	 * @param mixed $tier  The declared tier.
	 * @param int   $order The position's place in the chain.
	 *
	 * @return array<string, mixed>|null The position, or null when the tier is not an array or names no role.
	 */
	private function position(mixed $tier, int $order): ?array {
		if (is_array($tier) === false) {
			return null;
		}

		$role = trim((string)($tier['role'] ?? ''));
		if ($role === '') {
			return null;
		}

		$position = $this->withCarriedFields(position: ['order' => $order, 'role' => $role], tier: $tier);
		return $this->withForm(position: $position, tier: $tier);
	}//end position()

	/**
	 * Add the form the tier declares for its task, when it declares one.
	 *
	 * @param array<string, mixed> $position The position.
	 * @param array<string, mixed> $tier     The declared tier.
	 *
	 * @return array<string, mixed> The position.
	 */
	private function withForm(array $position, array $tier): array {
		$form = ApprovalPositionForm::record(declared: ($tier['form'] ?? null), schemaId: $this->schemaId);
		if ($form !== null) {
			$position['form'] = $form;
		}

		return $position;
	}//end withForm()

	/**
	 * Carry the tier's threshold and status fields onto its position, when declared.
	 *
	 * @param array<string, mixed> $position The position.
	 * @param array<string, mixed> $tier     The declared tier.
	 *
	 * @return array<string, mixed> The position.
	 */
	private function withCarriedFields(array $position, array $tier): array {
		foreach (['min', 'minAmount', 'statusOnApprove', 'statusOnReject'] as $carry) {
			if (array_key_exists($carry, $tier) === true) {
				$position[$carry] = $tier[$carry];
			}
		}

		return $position;
	}//end withCarriedFields()
}//end class
