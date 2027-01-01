<?php

/**
 * SourceEventsInterface: Announce that a source was created, updated or deleted.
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
 * Announce that a source was created, updated or deleted.
 *
 * One role of EntityEventsInterface, which extends every role.
 */
interface SourceEventsInterface {

	/**
	 * A source was created.
	 *
	 * @param Entity $source The stored source.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function sourceCreated(Entity $source): void;

	/**
	 * A source was updated.
	 *
	 * @param Entity $newSource The source as stored now.
	 * @param Entity $oldSource The source as it was before the write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function sourceUpdated(Entity $newSource, Entity $oldSource): void;

	/**
	 * A source was deleted.
	 *
	 * @param Entity $source The deleted source.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
	 */
	public function sourceDeleted(Entity $source): void;
}//end interface
