<?php

/**
 * OpenRegister event: base of the events fired when an updated object crosses a geo-fence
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\EventDispatcher\Event;

/**
 * What an enter or an exit event carries: the object, the geo-fence and the time.
 *
 * @spec openspec/changes/geo-fence-enter-exit-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-entering-a-geo-fence
 */
abstract class AbstractGeoFenceMoveEvent extends Event {
	/**
	 * The geo-fence's name.
	 *
	 * @var string
	 */
	private readonly string $fenceName;

	/**
	 * The geo-fence's boundary id.
	 *
	 * @var string
	 */
	private readonly string $fenceBoundary;

	/**
	 * Build the event.
	 *
	 * @param ObjectEntity $object The updated object, as it is now.
	 * @param array{name: string, boundaryId: string} $geoFence The geo-fence's name and boundary id.
	 * @param DateTimeImmutable $occurredAt When the update happened.
	 */
	public function __construct(
		private readonly ObjectEntity $object,
		array $geoFence,
		private readonly DateTimeImmutable $occurredAt = new DateTimeImmutable(),
	) {
		parent::__construct();
		$this->fenceName     = $geoFence['name'];
		$this->fenceBoundary = $geoFence['boundaryId'];
	}//end __construct()

	/**
	 * The updated object.
	 *
	 * @return ObjectEntity
	 */
	public function getObject(): ObjectEntity {
		return $this->object;
	}//end getObject()

	/**
	 * The name of the geo-fence that was crossed.
	 *
	 * @return string
	 */
	public function getGeoFenceName(): string {
		return $this->fenceName;
	}//end getGeoFenceName()

	/**
	 * The boundary id of the geo-fence.
	 *
	 * @return string
	 */
	public function getBoundaryId(): string {
		return $this->fenceBoundary;
	}//end getBoundaryId()

	/**
	 * When the update happened.
	 *
	 * @return DateTimeImmutable
	 */
	public function getOccurredAt(): DateTimeImmutable {
		return $this->occurredAt;
	}//end getOccurredAt()
}//end class
