<?php

/**
 * OpenRegister Schema Import — ProviderCheckBudget.
 *
 * The request budget of one provider in one run, and whether the provider stopped answering.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Check;

/**
 * Counts the requests a run spends on one provider and remembers the error that stopped it.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class ProviderCheckBudget {

	/**
	 * The default number of requests per provider per run (design.md section 9).
	 */
	public const DEFAULT_LIMIT = 30;

	/**
	 * Requests spent so far.
	 *
	 * @var integer
	 */
	private int $spent = 0;

	/**
	 * The error code that stopped the provider in this run, or null.
	 *
	 * @var string|null
	 */
	private ?string $stoppedBy = null;

	/**
	 * Constructor.
	 *
	 * @param int $limit The number of requests allowed.
	 */
	public function __construct(
		private readonly int $limit = self::DEFAULT_LIMIT,
	) {
	}//end __construct()

	/**
	 * Spend one request when the budget allows it.
	 *
	 * @return bool True when the request may be made.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function spend(): bool {
		if ($this->spent >= $this->limit) {
			return false;
		}

		$this->spent++;
		return true;
	}//end spend()

	/**
	 * Stop the provider for the rest of the run: no retry after unreachable or rate limited.
	 *
	 * @param string $error The error code.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function stop(string $error): void {
		$this->stoppedBy = $error;
	}//end stop()

	/**
	 * The error code that stopped the provider, or null while it answers.
	 *
	 * @return string|null The error code.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function stoppedBy(): ?string {
		return $this->stoppedBy;
	}//end stoppedBy()

	/**
	 * The number of requests spent.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function spent(): int {
		return $this->spent;
	}//end spent()

}//end class
