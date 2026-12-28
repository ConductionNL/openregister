<?php

/**
 * ObjectLinkUse: what a link was used for, and where from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The audit action of one use of an access link and the address it came from, as
 * {@see \OCA\OpenRegister\Kernel\Contracts\ObjectAccessLinksInterface::recordObjectUse()} takes them.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */
final readonly class ObjectLinkUse {

	/**
	 * Bundle the use.
	 *
	 * @param string      $act       The audit action.
	 * @param string|null $ipAddress The address it came from, when known.
	 */
	public function __construct(
		public string $act,
		public ?string $ipAddress,
	) {
	}//end __construct()
}//end class
