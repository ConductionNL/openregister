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
	 * Constructor; build one with {@see self::toOwner()} or {@see self::quietlyTo()}.
	 *
	 * @param string $newOwner       The user id of the new owner.
	 * @param bool   $quietForCaller True to send no notice when the previous owner is the caller.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Private: only the named constructors below pass the flag.
	 */
	private function __construct(
		public readonly string $newOwner,
		public readonly bool $quietForCaller,
	) {
	}//end __construct()

	/**
	 * A handover whose previous owner is told, also when that owner is the caller.
	 *
	 * @param string $newOwner The user id of the new owner.
	 *
	 * @return self The handoff.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public static function toOwner(string $newOwner): self {
		return new self(newOwner: $newOwner, quietForCaller: false);
	}//end toOwner()

	/**
	 * A handover that sends no notice when the previous owner is the caller.
	 *
	 * Used by a caller that hands over records it held itself, such as a flow whose run identity owned them.
	 *
	 * @param string $newOwner The user id of the new owner.
	 *
	 * @return self The handoff.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public static function quietlyTo(string $newOwner): self {
		return new self(newOwner: $newOwner, quietForCaller: true);
	}//end quietlyTo()
}//end class
