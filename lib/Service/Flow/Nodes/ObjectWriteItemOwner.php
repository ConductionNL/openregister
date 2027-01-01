<?php

/**
 * What an object-write step's `owner` did for one item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * The owner half of {@see ObjectWriteItem}: the account the step's `owner`
 * resolved to, whether the write moved the object to it, the uid that named
 * no account, and whether the stored owner was the run identity.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
final class ObjectWriteItemOwner
{
	/**
	 * The account the step's `owner` resolved to for this item, or null.
	 *
	 * @var string|null
	 */
	public ?string $uid = null;

	/**
	 * Whether the write moved (or, in a dry run, would move) an existing object to that owner.
	 *
	 * @var boolean
	 */
	public bool $changed = false;

	/**
	 * The uid the step's `owner` named that is no account ('' when it resolved to nothing), or null.
	 *
	 * @var string|null
	 */
	public ?string $unresolved = null;

	/**
	 * Whether the stored object's owner is the run identity, so its handover needs no notice to it.
	 *
	 * @var boolean
	 */
	public bool $fromRunIdentity = false;
}//end class
