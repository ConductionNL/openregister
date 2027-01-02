<?php

/**
 * OpenRegister EvaluationClock
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use DateTimeImmutable;

/**
 * The "now" a calculation is evaluated at: the real clock, or a fixed instant.
 *
 * The moment search (design D-4) evaluates a calculation at instants ahead of
 * the real clock to find when its value changes, so the evaluator reads the
 * time from here instead of constructing it.
 */
final class EvaluationClock
{
    /**
     * Constructor.
     *
     * @param DateTimeImmutable|null $fixed The instant to evaluate at, or null for the real clock.
     *
     * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
     */
    public function __construct(
        private readonly ?DateTimeImmutable $fixed=null,
    ) {
    }//end __construct()

    /**
     * The current instant of this clock.
     *
     * @return DateTimeImmutable The fixed instant, or the real time.
     *
     * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
     */
    public function now(): DateTimeImmutable
    {
        return ($this->fixed ?? new DateTimeImmutable('now'));
    }//end now()
}//end class
