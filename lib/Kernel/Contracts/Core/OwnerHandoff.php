<?php

/**
 * OwnerHandoff: who an object goes to, and whether its previous owner hears of it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * A handover of one object, without its children, as {@see RecordOwnerAssignmentInterface} takes it.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class OwnerHandoff {

	/**
	 * True to send no notice when the previous owner is the caller.
	 *
	 * Set by a caller that hands over records it held itself, such as a flow
	 * whose run identity owned them.
	 *
	 * @var boolean
	 */
	public bool $quietForCaller = false;

	/**
	 * Constructor.
	 *
	 * @param string $newOwner The user id of the new owner.
	 */
	public function __construct(public readonly string $newOwner) {
	}//end __construct()
}//end class
