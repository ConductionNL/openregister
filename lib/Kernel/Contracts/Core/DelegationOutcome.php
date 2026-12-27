<?php

/**
 * OpenRegister DelegationOutcome
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contracts
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The answer to "may this principal act as that account, now?", as a caller outside Core reads it.
 *
 * Core answers with its own verdict, which also carries the grant row; this view keeps only what
 * a caller decides on: whether it is permitted, the reason code and the human-readable detail.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class DelegationOutcome {

	/**
	 * Consent was asked for and has not been answered yet; the same code as Core's verdict.
	 *
	 * @var string
	 */
	public const REASON_PENDING = 'pending';

	/**
	 * The delegation store could not be read; the same code as Core's verdict.
	 *
	 * @var string
	 */
	public const REASON_UNREADABLE = 'unreadable';

	/**
	 * Constructor.
	 *
	 * @param bool   $permitted Whether the principal may act as the account.
	 * @param string $reason    The reason code.
	 * @param string $detail    Why, in words.
	 */
	public function __construct(
		public readonly bool $permitted,
		public readonly string $reason,
		public readonly string $detail,
	) {
	}//end __construct()
}//end class
