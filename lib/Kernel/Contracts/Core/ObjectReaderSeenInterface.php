<?php

/**
 * Core port role: whether a user saw an object, and marking it seen or unread.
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

use DateTime;
use OCA\OpenRegister\Db\ObjectReadState;

/**
 * Whether a user saw an object, and marking it seen or unread.
 *
 * A role of ObjectReaderInterface, implemented by Db/MagicMapper; type a caller
 * against the role it uses instead of the whole reader.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectReaderSeenInterface {

	/**
	 * Whether and when a user last saw an object.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object.
	 *
	 * @return ObjectReadState|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function readState(string $userId, string $objectUuid): ?ObjectReadState;

	/**
	 * Record that a user saw an object, at $seenAt or now; an existing read state is refreshed.
	 *
	 * The caller passes plain values, so an area outside Core records a sighting without building
	 * Core's read-state entity.
	 *
	 * @param string        $userId     The user.
	 * @param string        $objectUuid The object.
	 * @param string|null   $register   The object's register, when known.
	 * @param string|null   $schema     The object's schema, when known.
	 * @param DateTime|null $seenAt     When it was seen, or null for now.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function markSeen(
		string $userId,
		string $objectUuid,
		?string $register=null,
		?string $schema=null,
		?DateTime $seenAt=null
	): void;

	/**
	 * Put an object back to unread for a user.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object.
	 *
	 * @return bool Whether a read state was removed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function markUnread(string $userId, string $objectUuid): bool;
}//end interface
