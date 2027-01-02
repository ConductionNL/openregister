<?php

/**
 * A user's sighting of an object, as plain values an area outside Core can build.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;

/**
 * Who saw which object, where it lives when known, and when it was seen.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final readonly class ObjectSighting {
	/**
	 * Hold one sighting.
	 *
	 * @param string        $userId     The user.
	 * @param string        $objectUuid The object.
	 * @param string|null   $register   The object's register, when known.
	 * @param string|null   $schema     The object's schema, when known.
	 * @param DateTime|null $seenAt     When it was seen, or null for now.
	 */
	public function __construct(
		public string $userId,
		public string $objectUuid,
		public ?string $register=null,
		public ?string $schema=null,
		public ?DateTime $seenAt=null,
	) {
	}//end __construct()
}//end class
