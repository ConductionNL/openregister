<?php

/**
 * DestructionDualApproval
 *
 * Whether a destruction list needs a second approval: when any schema of its
 * objects asks for one in its archive settings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * The dual-approval rule of a destruction list.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class DestructionDualApproval {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Reads a schema's archive settings.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * Check if any objects in the destruction list require dual approval.
	 *
	 * @param array $listData The destruction list data
	 *
	 * @return bool True if dual approval is required
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function requiredFor(array $listData): bool {
		$schemaIds = array_unique(
			array_column($listData['objects'] ?? [], 'schema')
		);

		foreach ($schemaIds as $schemaId) {
			if ($schemaId !== null && $this->schemaRequiresDualApproval(schemaId: $schemaId) === true) {
				return true;
			}
		}

		return false;
	}//end requiredFor()

	/**
	 * Whether a schema's archive settings require dual approval; an unreadable schema does not.
	 *
	 * @param mixed $schemaId The schema id
	 *
	 * @return bool True if dual approval is required
	 */
	private function schemaRequiresDualApproval(mixed $schemaId): bool {
		try {
			$archive = $this->schemaMapper->find((int)$schemaId)->getArchive();
		} catch (Exception $e) {
			return false;
		}

		return ($archive['requireDualApproval'] ?? false) === true;
	}//end schemaRequiresDualApproval()
}//end class
