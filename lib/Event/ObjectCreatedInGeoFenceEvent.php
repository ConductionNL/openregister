<?php

/**
 * OpenRegister event: an object was created inside a geo-fence
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\EventDispatcher\Event;

/**
 * Fired once per geo-fence when an object is created inside it.
 *
 * Webhooks and n8n subscribe to it like to any other object event. It
 * carries the object, the geo-fence's name and its boundary id.
 *
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
 */
class ObjectCreatedInGeoFenceEvent extends Event {
	/**
	 * Build the event.
	 *
	 * @param ObjectEntity $object       The created object.
	 * @param string       $geoFenceName The geo-fence's name.
	 * @param string       $boundaryId   The geo-fence's boundary id.
	 */
	public function __construct(
		private readonly ObjectEntity $object,
		private readonly string $geoFenceName,
		private readonly string $boundaryId,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The created object.
	 *
	 * @return ObjectEntity
	 */
	public function getObject(): ObjectEntity {
		return $this->object;
	}//end getObject()

	/**
	 * The name of the geo-fence the object was created in.
	 *
	 * @return string
	 */
	public function getGeoFenceName(): string {
		return $this->geoFenceName;
	}//end getGeoFenceName()

	/**
	 * The boundary id of the geo-fence.
	 *
	 * @return string
	 */
	public function getBoundaryId(): string {
		return $this->boundaryId;
	}//end getBoundaryId()
}//end class
