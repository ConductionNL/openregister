<?php

/**
 * OpenRegister CaseItemDeadline
 *
 * One deadline of a plan item: the item, whether it is the due or the expiry deadline, and when it falls.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;

/**
 * The item, the purpose and the moment of one plan-item deadline.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
final class CaseItemDeadline {

	/**
	 * Constructor.
	 *
	 * @param CaseItem          $item     The plan item.
	 * @param string            $purpose  `due` or `expiry` (FlowTimer::PURPOSE_*).
	 * @param DateTimeInterface $deadline When it falls.
	 */
	public function __construct(
		public readonly CaseItem $item,
		public readonly string $purpose,
		public readonly DateTimeInterface $deadline,
	) {
	}//end __construct()

	/**
	 * The budget and anchor of this deadline's timer: a whole number of hours
	 * (calendar days past the hour bound), the anchor set back so anchor + budget
	 * is the deadline.
	 *
	 * @param int $seconds How far ahead the deadline is.
	 *
	 * @return array{sla: array{value: int, unit: string}, anchorEvent: string, anchorEventAt: string} The timing keys.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 */
	public function timing(int $seconds): array {
		$unit = SlaCalculatorInterface::UNIT_HOURS;
		$step = 3600;
		if ((int)ceil($seconds / 3600) > SlaCalculatorInterface::MAX_VALUE) {
			$unit = SlaCalculatorInterface::UNIT_CALENDAR_DAYS;
			$step = 86400;
		}

		$value = max(SlaCalculatorInterface::MIN_VALUE, (int)ceil($seconds / $step));
		$anchor = DateTimeImmutable::createFromInterface($this->deadline)->modify(sprintf('-%d seconds', $value * $step));

		return [
			'sla' => ['value' => $value, 'unit' => $unit],
			'anchorEvent' => 'case.item.active',
			'anchorEventAt' => $anchor->format(DATE_ATOM),
		];
	}//end timing()
}//end class
