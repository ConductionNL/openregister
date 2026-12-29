<?php

/**
 * OrganisationEventsInterface: Announce that an organisation was created, updated or deleted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\EntityEvents
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\EntityEvents;

use OCP\AppFramework\Db\Entity;

/**
 * Announce that an organisation was created, updated or deleted.
 *
 * One role of AppEntityEventsInterface: the organisation mapper depends on this role only.
 */
interface OrganisationEventsInterface {

	/**
	 * An organisation was created.
	 *
	 * @param Entity $organisation The stored organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function organisationCreated(Entity $organisation): void;

	/**
	 * An organisation was updated.
	 *
	 * @param Entity $newOrganisation The organisation as stored now.
	 * @param Entity $oldOrganisation The organisation as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function organisationUpdated(Entity $newOrganisation, Entity $oldOrganisation): void;

	/**
	 * An organisation was deleted.
	 *
	 * @param Entity $organisation The deleted organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function organisationDeleted(Entity $organisation): void;
}//end interface
