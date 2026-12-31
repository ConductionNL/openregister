<?php

/**
 * The write helpers a single-object save builds for itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\ObjectVersionHandler;
use OCA\OpenRegister\Service\Object\OwnIdProperty;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The helpers a save writes through: version stamps, the nested-save transaction,
 * the own-identifier property and the reference event dispatcher.
 *
 * SaveObject kept each of these on its own field; held together they keep its field
 * count within the phpmd limit. Nothing here carries per-save state.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class SaveObjectWriting {
	/**
	 * Stamps `@self.version` on create and bumps it on update.
	 *
	 * @var ObjectVersionHandler
	 */
	public readonly ObjectVersionHandler $versions;

	/**
	 * Reads and strips a schema's own identifier property.
	 *
	 * @var OwnIdProperty
	 */
	public readonly OwnIdProperty $ownId;

	/**
	 * Bundle the helpers. The version handler and the own-identifier helper hold no state
	 * and need nothing, so they are built here.
	 *
	 * @param NestedSaveTransaction $nestedSave Runs a save that writes nested objects as one transaction.
	 * @param ?IEventDispatcher     $dispatcher Event dispatcher for reference events.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly NestedSaveTransaction $nestedSave,
		public readonly ?IEventDispatcher $dispatcher = null,
	) {
		$this->versions = new ObjectVersionHandler();
		$this->ownId    = new OwnIdProperty();
	}//end __construct()
}//end class
