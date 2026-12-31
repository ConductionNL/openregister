<?php
/**
 * DelegationVerdictInterface: what a caller outside Core reads of a delegation verdict.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Whether one principal may act as another, and why.
 *
 * Implemented by Core's Service/Delegation/DelegationVerdict. Flows (Processes)
 * read verdicts only through this port, so the value object itself is not exposed.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
interface DelegationVerdictInterface {

	/**
	 * Somebody was asked and has not answered yet.
	 */
	public const REASON_PENDING = 'pending';

	/**
	 * The delegation store could not be read, so the answer is no.
	 */
	public const REASON_UNREADABLE = 'unreadable';

	/**
	 * Whether the principal may act as the other user.
	 *
	 * @return boolean True when permitted.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function permitted(): bool;

	/**
	 * The reason code, one of the REASON_* constants of the implementation.
	 *
	 * @return string The reason.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function reason(): string;

	/**
	 * A sentence a person can read, saying why.
	 *
	 * @return string The detail.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function detail(): string;

	/**
	 * Whether asking the user for consent could change the answer.
	 *
	 * @return boolean True when a consent request makes sense.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function mayRequestConsent(): bool;
}//end interface
