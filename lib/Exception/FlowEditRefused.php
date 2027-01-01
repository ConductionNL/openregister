<?php

/**
 * A caller who may see a flow tried to change it, and is not its owner.
 *
 * A share grants read or run, never edit: the definition, the share list and
 * `credentialIdentity` stay the owner's (shared-credentials-and-flows, design
 * D4 and D8). Administrators keep access.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use RuntimeException;

/**
 * Refusal of an edit to a flow the caller does not own; the controller answers 403.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
class FlowEditRefused extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string $message What the caller reads.
	 */
	public function __construct(string $message = 'Only the owner of this flow can change it. A share lets you see or run it, not edit it.') {
		parent::__construct(message: $message);
	}//end __construct()
}//end class
