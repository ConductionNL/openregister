<?php

/**
 * Fires the calculation moments that have come due.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Moment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use DateTimeImmutable;
use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\CalculationMomentMapper;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Firing of design D-4: each due moment is claimed once (its row is deleted). A calculation moment re-saves
 * its object as the system under the `scheduled` write cause; that save re-materialises the calculation, fires
 * the `calculatedChange` rules through the normal update events and arms the next moment. A rule moment goes
 * to RuleMomentDispatch.
 *
 * A firing that fails is armed again an hour later; an object that no longer exists loses its moments.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class MomentFiring {

	/**
	 * How long a failed firing waits before it is tried again, in seconds.
	 */
	public const RETRY_SECONDS = 3600;

	/**
	 * Constructor.
	 *
	 * @param CalculationMomentMapper $moments The moments, stored as FlowTimer moment rows.
	 * @param MomentResave            $resave  Loads and re-saves the moment's object.
	 * @param RuleMomentDispatch      $rules   Fires the moment of a `calculatedChange` rule.
	 * @param LoggerInterface         $logger  Structured logging.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly CalculationMomentMapper $moments,
		private readonly MomentResave $resave,
		private readonly RuleMomentDispatch $rules,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Fire the moments due at $now, at most $batch of them.
	 *
	 * @param DateTimeImmutable $now   The clock.
	 * @param int               $batch At most this many moments.
	 *
	 * @return array{fired: int, gone: int, failed: int, skipped: int, truncated: bool} The tally of the pass.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function fire(DateTimeImmutable $now, int $batch): array {
		$tally = ['fired' => 0, 'gone' => 0, 'failed' => 0, 'skipped' => 0];
		$due   = $this->moments->findDue(now: $now, limit: $batch);
		foreach ($due as $moment) {
			$outcome = $this->fireOne(moment: $moment, now: $now);
			$tally[$outcome]++;
		}

		return [...$tally, 'truncated' => count($due) >= $batch];
	}//end fire()

	/**
	 * Claim and fire one moment; a failed firing is armed again later.
	 *
	 * @param CalculationMoment $moment The due moment.
	 * @param DateTimeImmutable $now    The clock.
	 *
	 * @return 'fired'|'gone'|'failed'|'skipped' What happened.
	 */
	private function fireOne(CalculationMoment $moment, DateTimeImmutable $now): string {
		if ($this->moments->claim(moment: $moment) === false) {
			// Claimed by another runner.
			return 'skipped';
		}

		try {
			return $this->fireClaimed(moment: $moment);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[CalculationMoment] firing ' . $moment->getSubject() . ' of ' . $moment->getObjectUuid() . ' failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			$this->moments->retry(moment: $moment, dueAt: $now->modify('+' . self::RETRY_SECONDS . ' seconds'));
			return 'failed';
		}
	}//end fireOne()

	/**
	 * Fire a claimed moment on its object: re-save it for a calculation, hand a rule to RuleMomentDispatch.
	 *
	 * @param CalculationMoment $moment The claimed moment.
	 *
	 * @return 'fired'|'gone'|'skipped' What happened; skipped when the schema no longer declares the rule.
	 */
	private function fireClaimed(CalculationMoment $moment): string {
		$object = $this->resave->load(moment: $moment);
		if ($object === null) {
			$this->moments->deleteForObject(objectUuid: $moment->getObjectUuid());
			return 'gone';
		}

		if ($moment->isCalculation() === true) {
			$this->resave->resave(moment: $moment, object: $object);
			return 'fired';
		}

		if ($this->rules->fire(moment: $moment, object: $object) === false) {
			return 'skipped';
		}

		return 'fired';
	}//end fireClaimed()

}//end class
