<?php

/**
 * OpenRegister ApprovalChainPositions
 *
 * Compiles the declared `approvers` of an approval chain into the ordered
 * positions of its task template.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Task\ApprovalPositionForm;

/**
 * Turns declared approver tiers into positions.
 */
class ApprovalChainPositions {
	/**
	 * One ordered position per usable `approvers` entry.
	 *
	 * @param array<int, mixed> $approvers The declared approver tiers.
	 * @param int               $schemaId  The owning schema id, the subject of a position's form.
	 *
	 * @return array<int, array<string, mixed>> The ordered positions.
	 */
	public function compile(array $approvers, int $schemaId): array
	{
		$positions = [];
		foreach ($approvers as $tier) {
			$position = $this->position(tier: $tier, schemaId: $schemaId);
			if ($position !== null) {
				$positions[] = ['order' => (count($positions) + 1)] + $position;
			}
		}

		return $positions;
	}//end compile()

	/**
	 * One position from a declared approver tier, without its place in the chain.
	 *
	 * The caller numbers the positions it keeps, so the order is set there.
	 *
	 * @param mixed $tier     The declared tier.
	 * @param int   $schemaId The owning schema id, the subject of a position's form.
	 *
	 * @return array<string, mixed>|null The position, or null when the tier is not an array or names no role.
	 */
	private function position(mixed $tier, int $schemaId): ?array
	{
		if (is_array($tier) === false) {
			return null;
		}

		$role = trim((string)($tier['role'] ?? ''));
		if ($role === '') {
			return null;
		}

		$position = $this->withCarriedFields(position: ['role' => $role], tier: $tier);

		return $this->withForm(position: $position, tier: $tier, schemaId: $schemaId);
	}//end position()

	/**
	 * Add the tier's declared form to its position, when it records one.
	 *
	 * @param array<string, mixed> $position The position.
	 * @param array<string, mixed> $tier     The declared tier.
	 * @param int                  $schemaId The owning schema id, the subject of the form.
	 *
	 * @return array<string, mixed> The position.
	 */
	private function withForm(array $position, array $tier, int $schemaId): array
	{
		$form = ApprovalPositionForm::record(declared: ($tier['form'] ?? null), schemaId: $schemaId);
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
	private function withCarriedFields(array $position, array $tier): array
	{
		foreach (['min', 'minAmount', 'statusOnApprove', 'statusOnReject'] as $carry) {
			if (array_key_exists($carry, $tier) === true) {
				$position[$carry] = $tier[$carry];
			}
		}

		return $position;
	}//end withCarriedFields()
}//end class
