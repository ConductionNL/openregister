<?php

/**
 * A fresh flow stamped with the caller as owner and their active organisation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Stamps a new flow from the server side: owner and organisation are never
 * taken from a payload, and a create that cannot resolve either is refused.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class NewFlowStamp {

	/**
	 * Constructor.
	 *
	 * @param FlowCaller $caller Who is asking, and which organisation is theirs.
	 */
	public function __construct(
		private readonly FlowCaller $caller,
	) {
	}//end __construct()

	/**
	 * A fresh flow stamped with the caller as owner and their active organisation.
	 *
	 * REFUSE rather than stamp nulls. `Flow::belongsTo()` is fail-closed on
	 * both sides, so a flow with no organisation belongs to nobody: it does not
	 * appear in index(), find() refuses it, and it can never be run or edited
	 * again. It also holds the invariant the run side depends on: a flow
	 * without an owner makes every run it fires unattributable.
	 *
	 * @param string      $app  The owning app id.
	 * @param string|null $uuid The uuid the create asked for (checked free), or null to mint one.
	 *
	 * @return Flow The new, unsaved flow.
	 *
	 * @throws DoesNotExistException When the caller has no owner or organisation.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function create(string $app, ?string $uuid): Flow {
		['owner' => $owner, 'organisation' => $organisation] = $this->caller->ownership();
		if ($owner === null || $organisation === null) {
			throw new DoesNotExistException(
				'A flow needs a signed-in owner and an active organisation; refusing to create one that belongs to nobody.'
			);
		}

		$flow = new Flow();
		$flow->setUuid(($uuid ?? self::newUuid()));
		$flow->setCreated(new DateTime());
		$flow->setApp($app);
		$flow->setOwner($owner);
		$flow->setOrganisation($organisation);

		return $flow;
	}//end create()

	/**
	 * A random (version 4) uuid.
	 *
	 * @return string The uuid.
	 */
	private static function newUuid(): string {
		$data    = random_bytes(16);
		$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
		$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end newUuid()
}//end class
