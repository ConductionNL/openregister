<?php

/**
 * ScanAccess: what the caller may see of one scanned table, decided before the SQL is built.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The caller's access to one scanned table: its organisation scope and its row rule.
 *
 * Both are decided by the list path's own handlers (MagicOrganizationHandler,
 * RbacRowPredicate); a scan only renders them.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanAccess {

	/**
	 * The rows the caller's `crossOrganisation` rules admit, ORed into the boundary as the list does.
	 *
	 * @var string|null
	 */
	private ?string $branch = null;

	/**
	 * Record the caller's access.
	 *
	 * @param array{mode: string, uuids: array<int, string>} $organisationScope The organisation scope
	 * @param string|null                                    $rowPredicate      The row-level read rule, null when none applies
	 */
	public function __construct(
		public readonly array $organisationScope,
		public readonly ?string $rowPredicate = null,
	) {
	}//end __construct()

	/**
	 * The same access with the cross-organisation branch the list ORs into the organisation boundary.
	 *
	 * @param string $branch The rows the caller's `crossOrganisation` rules admit, as SQL
	 *
	 * @return self
	 */
	public function withBranch(string $branch): self {
		$copy         = new self(organisationScope: $this->organisationScope, rowPredicate: $this->rowPredicate);
		$copy->branch = $branch;

		return $copy;
	}//end withBranch()

	/**
	 * The cross-organisation branch, null when the boundary has none.
	 *
	 * @return string|null
	 */
	public function organisationBranch(): ?string {
		return $this->branch;
	}//end organisationBranch()
}//end class
