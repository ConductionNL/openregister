<?php

/**
 * What a recompute did: how many rows it changed, left and failed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/recompute-and-reindex-on-demand/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use OCA\OpenRegister\Command\RematerialiseRun;

/**
 * The counts of one recompute, and each failed row with its reason.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class RecomputeResult {

	/**
	 * The caller may not update the object.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public const REASON_FORBIDDEN = 'forbidden';

	/**
	 * No object of the schema has the id.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public const REASON_NOT_FOUND = 'not_found';

	/**
	 * An aggregate the calculations read could not be resolved.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public const REASON_AGGREGATE = 'aggregate';

	/**
	 * A calculation could not be evaluated.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public const REASON_CALCULATION = 'calculation';

	/**
	 * The save failed or did not materialise the new value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public const REASON_SAVE = 'save';

	/**
	 * Build a result.
	 *
	 * @param int                                           $touched   Rows changed, or that would change in a dry run.
	 * @param int                                           $unchanged Rows already holding their values.
	 * @param array<int, array{id: string, reason: string}> $failed    The failed rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		public readonly int $touched,
		public readonly int $unchanged,
		public readonly array $failed,
	) {
	}//end __construct()

	/**
	 * The result of a finished run.
	 *
	 * @param RematerialiseRun $run The run.
	 *
	 * @return self The result.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public static function fromRun(RematerialiseRun $run): self {
		return new self(touched: $run->touched, unchanged: $run->unchanged, failed: $run->failures);
	}//end fromRun()

	/**
	 * The answer the endpoint returns.
	 *
	 * @return array{touched: int, unchanged: int, failed: array<int, array{id: string, reason: string}>}
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function toArray(): array {
		return ['touched' => $this->touched, 'unchanged' => $this->unchanged, 'failed' => $this->failed];
	}//end toArray()
}//end class
