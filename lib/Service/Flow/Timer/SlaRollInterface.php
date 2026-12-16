<?php

/**
 * SlaRollInterface: the roll vocabulary and moving a moment off a non-working day.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeInterface;

/**
 * The roll vocabulary of {@see SlaCalculatorInterface} and the roll itself.
 */
interface SlaRollInterface {

	/**
	 * The end date is left where the budget put it. THE DEFAULT, and it is the
	 * default deliberately: rolling changes a deadline, and a deadline that
	 * moved without anybody asking is worse than one that lands on a Sunday.
	 *
	 * @var string
	 */
	public const ROLL_NONE = 'none';

	/**
	 * Move the end date forward to the first working day. This is the rule the
	 * Algemene termijnenwet states for a statutory term; whether a given term
	 * is one, and whether the calendar it is measured against lists the right
	 * days, are both questions for the administrator, not for this class.
	 *
	 * @var string
	 */
	public const ROLL_NEXT = 'next';

	/**
	 * Move the end date back to the last working day.
	 *
	 * @var string
	 */
	public const ROLL_PREVIOUS = 'previous';

	/**
	 * The whole roll vocabulary.
	 *
	 * @var array<int, string>
	 */
	public const ROLLS = [self::ROLL_NONE, self::ROLL_NEXT, self::ROLL_PREVIOUS];

	/**
	 * Move a moment off a non-working day, and say what moved it.
	 *
	 * @param DateTimeInterface $moment The computed moment.
	 * @param RollRule          $rule   Which way to roll, and the resolved calendar.
	 *
	 * @return array{at: \DateTimeImmutable, unrolledAt: ?\DateTimeImmutable, rolledBy: ?string} Where it ended up.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-budget-may-roll-its-end-date-to-a-working-day
	 */
	public function roll(DateTimeInterface $moment, RollRule $rule): array;
}//end interface
