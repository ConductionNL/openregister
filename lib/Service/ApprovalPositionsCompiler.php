<?php

/**
 * ApprovalPositionsCompiler — one ordered approval position per usable
 * `approvers` tier of an `x-openregister-approval` chain.
 *
 * Split out of {@see ApprovalChainAnnotationInstaller}, which keeps the
 * listener, the template head, rules and outcomes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Task\ApprovalPositionForm;

/**
 * Compiles approver tiers into positions.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
 */
final class ApprovalPositionsCompiler {

	/**
	 * One ordered position per usable `approvers` entry.
	 *
	 * @param array<int, mixed> $approvers The declared approver tiers.
	 * @param int               $schemaId  The owning schema id, the subject of a position's form.
	 *
	 * @return array<int, array<string, mixed>> The ordered positions.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
	 */
	public function compile(array $approvers, int $schemaId): array {
		$positions = [];
		foreach ($approvers as $tier) {
			$position = $this->position(tier: $tier, order: (count($positions) + 1), schemaId: $schemaId);
			if ($position !== null) {
				$positions[] = $position;
			}
		}

		return $positions;
	}//end compile()

	/**
	 * One position from a declared approver tier.
	 *
	 * @param mixed $tier     The declared tier.
	 * @param int   $order    The position's place in the chain.
	 * @param int   $schemaId The owning schema id, the subject of a position's form.
	 *
	 * @return array<string, mixed>|null The position, or null when the tier is not an array or names no role.
	 */
	private function position(mixed $tier, int $order, int $schemaId): ?array {
		if (is_array($tier) === false) {
			return null;
		}

		$role = trim((string)($tier['role'] ?? ''));
		if ($role === '') {
			return null;
		}

		$position = [
			'order' => $order,
			'role' => $role,
		];

		$position = $this->withCarriedFields(position: $position, tier: $tier);
		$form     = ApprovalPositionForm::record(declared: ($tier['form'] ?? null), schemaId: $schemaId);
		if ($form !== null) {
			$position['form'] = $form;
		}

		return $position;
	}//end position()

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
