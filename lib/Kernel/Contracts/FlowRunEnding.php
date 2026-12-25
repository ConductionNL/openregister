<?php

/**
 * FlowRunEnding: a flow run as it reached a terminal status.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The run's uuid, its terminal status and how many of its item writes failed.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
final class FlowRunEnding {

	/**
	 * How many item writes failed in the run.
	 *
	 * @var integer
	 */
	private int $failedWrites = 0;

	/**
	 * Constructor
	 *
	 * @param string $runUuid The run's public uuid.
	 * @param string $status  The terminal status it was persisted with.
	 */
	public function __construct(
		public readonly string $runUuid,
		public readonly string $status,
	) {
	}//end __construct()

	/**
	 * This ending with the run's failed-write count.
	 *
	 * @param int $count How many item writes failed; below zero reads as zero.
	 *
	 * @return self A copy carrying the count.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function withFailedWrites(int $count): self {
		$copy = clone $this;
		$copy->failedWrites = max(0, $count);

		return $copy;
	}//end withFailedWrites()

	/**
	 * How many item writes failed in the run.
	 *
	 * @return integer The count, 0 when none failed.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function failedWrites(): int {
		return $this->failedWrites;
	}//end failedWrites()
}//end class
