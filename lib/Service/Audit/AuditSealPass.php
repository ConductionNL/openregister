<?php

/**
 * AuditSealPass: the caps of one seal pass and who hears about each window.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use Closure;

/**
 * One seal pass: its caps and the callback told after each sealed window.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-bounded-resumable-seal-pass-shall-drain-unsealed-audit-rows-in-chain-order
 */
final readonly class AuditSealPass {
	/**
	 * Constructor.
	 *
	 * @param AuditSealCaps $caps     The row and time caps.
	 * @param Closure|null  $onWindow Called after each sealed window with the counters so far.
	 */
	public function __construct(
		public AuditSealCaps $caps,
		private ?Closure $onWindow=null,
	) {
	}//end __construct()

	/**
	 * Hand the counters to the window callback, when there is one.
	 *
	 * @param array<string, mixed> $counters The pass counters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-bounded-resumable-seal-pass-shall-drain-unsealed-audit-rows-in-chain-order
	 */
	public function report(array $counters): void {
		if ($this->onWindow !== null) {
			($this->onWindow)($counters);
		}
	}//end report()
}//end class
