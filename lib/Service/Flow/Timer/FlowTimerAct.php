<?php

/**
 * What one timer operation carries: who and when.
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
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * The acting identity and the clock of one timer operation.
 */
final class FlowTimerAct {

	/**
	 * The actor OpenRegister's lifecycle reconciler arms its timers as.
	 */
	public const ACTOR_LIFECYCLE = 'openregister-lifecycle';

	/**
	 * The origin of a timer OpenRegister arms from a schema's lifecycle declaration.
	 */
	public const ORIGIN_LIFECYCLE = 'lifecycle';

	/**
	 * Constructor.
	 *
	 * @param string|null            $actor     The acting identity.
	 * @param DateTimeImmutable      $now       The clock.
	 * @param DateTimeInterface|null $when      The moment the act names: the new anchor of a supersession.
	 * @param string|null            $origin    Who declared the timer, when not a person: ORIGIN_LIFECYCLE for a
	 *                                          timer OpenRegister arms from a schema's lifecycle declaration.
	 *                                          Only code sets it, never a request; it lets an expiry timer
	 *                                          without legal effect carry a `transition:` outcome.
	 */
	public function __construct(
		public readonly ?string $actor,
		public readonly DateTimeImmutable $now,
		public readonly ?DateTimeInterface $when = null,
		public readonly ?string $origin = null,
	) {
	}//end __construct()

	/**
	 * The act of OpenRegister's lifecycle reconciler at a moment; null is the real clock.
	 *
	 * @param DateTimeInterface|null $now The clock; null means the real clock.
	 *
	 * @return self The act.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
	 */
	public static function lifecycle(?DateTimeInterface $now = null): self {
		return new self(actor: self::ACTOR_LIFECYCLE, now: (new FlowTimerValues())->instant(now: $now), origin: self::ORIGIN_LIFECYCLE);
	}//end lifecycle()

	/**
	 * Whether OpenRegister arms the timer from a schema's lifecycle declaration.
	 *
	 * @return bool True for the lifecycle reconciler's act.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
	 */
	public function isLifecycle(): bool {
		return $this->origin === self::ORIGIN_LIFECYCLE;
	}//end isLifecycle()

	/**
	 * The act of one identity at a moment; null is the real clock.
	 *
	 * @param string|null            $actor The acting identity.
	 * @param DateTimeInterface|null $now   The clock; null means the real clock.
	 *
	 * @return self The act.
	 */
	public static function of(?string $actor, ?DateTimeInterface $now = null): self {
		return new self(actor: $actor, now: (new FlowTimerValues())->instant(now: $now));
	}//end of()
}//end class
