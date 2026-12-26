<?php

/**
 * The moment a scheduled message is to be sent: parsed, in the future, in UTC.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * A requested `sendAt` that parses and lies after the moment of the request,
 * held in UTC. Constructing one is the validation: an unparseable or past
 * moment never becomes a value.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */
final class ScheduledSendMoment {

	/**
	 * The moment, in UTC.
	 *
	 * @var DateTimeImmutable
	 */
	private readonly DateTimeImmutable $moment;

	/**
	 * Constructor.
	 *
	 * @param string            $value The requested moment (ISO 8601).
	 * @param DateTimeImmutable $now   The moment of the request.
	 *
	 * @throws InvalidArgumentException When it does not parse or is not in the future.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function __construct(string $value, DateTimeImmutable $now) {
		if (trim($value) === '') {
			throw new InvalidArgumentException('sendAt must be a date and time, such as 2026-11-16T08:00:00+01:00');
		}

		try {
			$moment = new DateTimeImmutable($value);
		} catch (Throwable) {
			throw new InvalidArgumentException('sendAt must be a date and time, such as 2026-11-16T08:00:00+01:00');
		}

		if ($moment <= $now) {
			throw new InvalidArgumentException('sendAt must be in the future');
		}

		$this->moment = $moment->setTimezone(new DateTimeZone('UTC'));
	}//end __construct()

	/**
	 * The moment as stored: ISO 8601 (ATOM) in UTC.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function atom(): string {
		return $this->moment->format(DateTimeInterface::ATOM);
	}//end atom()
}//end class
