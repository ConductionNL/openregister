<?php

/**
 * WorkingOffset: a calendar trigger's offset and the working calendar it is counted in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateInterval;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;

/**
 * The sign and unsigned interval of an offset, with the calendar that counts it.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class WorkingOffset {

	/**
	 * The sign: 1 for after the date, -1 for before it.
	 *
	 * @var integer
	 */
	public readonly int $sign;

	/**
	 * The unsigned interval.
	 *
	 * @var DateInterval
	 */
	public readonly DateInterval $interval;

	/**
	 * Constructor.
	 *
	 * @param array{0: int, 1: DateInterval} $duration The sign and the unsigned interval.
	 * @param WorkingCalendar                $calendar The calendar the offset is counted in.
	 */
	public function __construct(array $duration, public readonly WorkingCalendar $calendar) {
		[$this->sign, $this->interval] = $duration;
	}//end __construct()

	/**
	 * The offset's years and months, which count in plain calendar time.
	 *
	 * @return DateInterval
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function months(): DateInterval {
		return new DateInterval(sprintf('P%dY%dM', $this->interval->y, $this->interval->m));
	}//end months()
}//end class
