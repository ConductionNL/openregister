<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\\OpenRegister\\Service\\Object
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

namespace OCA\OpenRegister\Service\Object;

/**
 * The span of work whose object writes are quiet.
 *
 * A flow run that declared it suppresses events runs each step inside
 * run(); every object event dispatched meanwhile is stamped quiet by
 * ObjectEventGate. The depth is shared by every instance in the process,
 * so the scope holds however the services that write were built, and it
 * nests: a sub-flow started inside a quiet step stays quiet.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
class QuietWriteScope {
	/**
	 * How many quiet spans are open in this process.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * Run the work with its object writes quiet.
	 *
	 * @param callable $work The work to run.
	 *
	 * @return mixed What the work returned.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function run(callable $work): mixed {
		self::$depth++;
		try {
			return $work();
		} finally {
			self::$depth--;
		}
	}//end run()

	/**
	 * Whether object writes are quiet right now.
	 *
	 * @return bool True inside run().
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public function isActive(): bool {
		return self::$depth > 0;
	}//end isActive()
}//end class
