<?php

/**
 * Reads one referenced object as the acting identity, audited as a lookup.
 *
 * Split out of ExtendInputNode, whose class complexity and coupling sat over
 * the configured thresholds. Behaviour and messages are unchanged.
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
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use RuntimeException;

/**
 * The extend-references step's object read.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
class ExtendObjectRead {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Object reads (RBAC-enforcing).
	 * @param LookupReadInterface       $lookups Labels the reads as lookups.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LookupReadInterface $lookups,
	) {
	}//end __construct()

	/**
	 * Read one object as the acting identity, audited as a lookup.
	 *
	 * @param IUser  $owner      The acting identity.
	 * @param string $identifier The object's uuid or id.
	 *
	 * @return object The object.
	 *
	 * @throws Throwable When the object cannot be read or is not found.
	 */
	public function readAs(IUser $owner, string $identifier): object {
		return $this->objects->runAs(
			$owner,
			// The object is handed on to the next step, so the read is audited, as a
			// lookup: a flow step reading an object is not a person opening it.
			fn () => $this->lookups->asLookup(fn () => $this->objects->find(id: $identifier))
				?? throw new RuntimeException('Object not found')
		);
	}//end readAs()
}//end class
