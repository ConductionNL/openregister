<?php

/**
 * ObjectLinkUse: one use of an access link on an object, as components outside Core record it.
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
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

use OCA\OpenRegister\Contract\ObjectEntityInterface;

/**
 * The object a link was used on, the audit action, the address it came from and what else the audit entry carries.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */
final readonly class ObjectLinkUse {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntityInterface $object    The object the link was used on.
	 * @param string                $act       The audit action.
	 * @param string|null           $ipAddress The address it came from.
	 * @param array<string, mixed>  $context   What else the audit entry carries.
	 */
	public function __construct(
		public ObjectEntityInterface $object,
		public string $act,
		public ?string $ipAddress = null,
		public array $context = [],
	) {
	}//end __construct()
}//end class
