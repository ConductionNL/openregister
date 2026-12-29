<?php

/**
 * How one configuration import treats a flow: who a new flow belongs to, and
 * whether an unchanged graph is rewritten anyway.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;

/**
 * The owner and organisation a newly imported flow is stamped with, and whether the import is forced.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class FlowImportRequest {
	/**
	 * Constructor; use import() or reimport().
	 *
	 * @param string|null $owner        The owner stamped on a newly created flow.
	 * @param string|null $organisation The organisation stamped on a newly created flow.
	 * @param bool        $force        Re-publish even when the graph is unchanged.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Private; the two named constructors set it.
	 */
	private function __construct(
		public readonly ?string $owner,
		public readonly ?string $organisation,
		public readonly bool $force,
	) {
	}//end __construct()

	/**
	 * An import that leaves a flow with an unchanged graph alone.
	 *
	 * @param string|null $owner        The owner stamped on a newly created flow.
	 * @param string|null $organisation The organisation stamped on a newly created flow.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function import(?string $owner, ?string $organisation): self {
		return new self(owner: $owner, organisation: $organisation, force: false);
	}//end import()

	/**
	 * A forced import that rewrites and re-publishes a flow even when its graph is unchanged.
	 *
	 * @param string|null $owner        The owner stamped on a newly created flow.
	 * @param string|null $organisation The organisation stamped on a newly created flow.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function reimport(?string $owner, ?string $organisation): self {
		return new self(owner: $owner, organisation: $organisation, force: true);
	}//end reimport()

	/**
	 * A new flow under the given uuid, stamped with this import's owner, organisation and the current time.
	 *
	 * @param string $uuid The uuid from the configuration.
	 *
	 * @return Flow The unsaved flow.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function newFlow(string $uuid): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setOwner($this->owner);
		$flow->setOrganisation($this->organisation);
		$flow->setCreated(new DateTime());

		return $flow;
	}//end newFlow()
}//end class
