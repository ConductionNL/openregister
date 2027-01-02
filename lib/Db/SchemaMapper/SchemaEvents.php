<?php

/**
 * OpenRegister SchemaEvents
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Tells listeners that a schema was created, updated or deleted.
 *
 * Moved out of SchemaMapper so the mapper's file-level code stays small; the mapper
 * builds it over its own event dispatcher at each save.
 *
 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
 */
final class SchemaEvents {
	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher The dispatcher the events go through.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
	) {
	}//end __construct()

	/**
	 * Dispatch a SchemaCreatedEvent for an inserted schema.
	 *
	 * @param Schema $schema The inserted schema.
	 *
	 * @return void
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function created(Schema $schema): void {
		$this->dispatcher->dispatchTyped(new SchemaCreatedEvent(schema: $schema));
	}//end created()

	/**
	 * Dispatch a SchemaUpdatedEvent for a saved schema.
	 *
	 * @param Schema $old The stored row before the save.
	 * @param Schema $new The saved schema.
	 *
	 * @return void
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function updated(Schema $old, Schema $new): void {
		$this->dispatcher->dispatchTyped(new SchemaUpdatedEvent(newSchema: $new, oldSchema: $old));
	}//end updated()

	/**
	 * Dispatch a SchemaDeletedEvent for a deleted schema.
	 *
	 * @param Schema $schema The deleted schema.
	 *
	 * @return void
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function deleted(Schema $schema): void {
		$this->dispatcher->dispatchTyped(new SchemaDeletedEvent(schema: $schema));
	}//end deleted()
}//end class
