<?php

/**
 * ReindexRun: the queued reindex run a job names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use InvalidArgumentException;

/**
 * The run key a reindex start() queued and the administrator who started it.
 *
 * The background job reads both from its argument; the service reindexes the
 * stored selection of the run as that administrator.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
final class ReindexRun {

	/**
	 * The key start() returned.
	 *
	 * @var non-empty-string
	 */
	public readonly string $runKey;

	/**
	 * The administrator who started the run.
	 *
	 * @var non-empty-string
	 */
	public readonly string $actor;

	/**
	 * The run a reindex job argument names.
	 *
	 * @param mixed $argument `{"run": "<key>", "actor": "<uid>"}`, as the run store queued it.
	 *
	 * @throws InvalidArgumentException When the argument does not name both the run key and the administrator.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function __construct(mixed $argument) {
		$this->runKey = self::nameAt(argument: $argument, key: 'run');
		$this->actor  = self::nameAt(argument: $argument, key: 'actor');

	}//end __construct()

	/**
	 * The non-empty string the argument holds under a key.
	 *
	 * @param mixed  $argument The job argument.
	 * @param string $key      `run` or `actor`.
	 *
	 * @return non-empty-string The name.
	 *
	 * @throws InvalidArgumentException When the argument holds no non-empty string under the key.
	 */
	private static function nameAt(mixed $argument, string $key): string {
		$value = null;
		if (is_array($argument) === true) {
			$value = ($argument[$key] ?? null);
		}

		if (is_string($value) === false || $value === '') {
			throw new InvalidArgumentException('A reindex run names its run key and the administrator who started it.');
		}

		return $value;

	}//end nameAt()
}//end class
