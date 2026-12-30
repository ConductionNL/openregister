<?php
/**
 * UnreadableDelegationVerdict: the fail-closed answer when the delegation store cannot be reached.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictInterface;

/**
 * A refusal with reason "unreadable", built by Flows when it cannot ask Core at all.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class UnreadableDelegationVerdict implements DelegationVerdictInterface {

	/**
	 * Constructor.
	 *
	 * @param string $detail Why the store gave no answer.
	 */
	public function __construct(
		private readonly string $detail
	) {
	}//end __construct()

	/**
	 * Never permitted: an unreadable store refuses.
	 *
	 * @return boolean Always false.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function permitted(): bool {
		return false;
	}//end permitted()

	/**
	 * The reason code.
	 *
	 * @return string Always REASON_UNREADABLE.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function reason(): string {
		return self::REASON_UNREADABLE;
	}//end reason()

	/**
	 * Why the store gave no answer.
	 *
	 * @return string The detail.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function detail(): string {
		return $this->detail;
	}//end detail()

	/**
	 * Asking for consent cannot help while the store is unreachable.
	 *
	 * @return boolean Always false.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function mayRequestConsent(): bool {
		return false;
	}//end mayRequestConsent()
}//end class
