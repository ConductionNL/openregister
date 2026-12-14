<?php

/**
 * OpenRegister DeletionDelegates
 *
 * Who else takes part in an object delete: external object-source providers and the object-event listeners.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The writable object-source providers a delete is handed to, and the dispatcher that announces it.
 *
 * Every part is optional: without them a delete stays local and unannounced.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class DeletionDelegates {

	/**
	 * Constructor.
	 *
	 * @param ObjectSourceRegistry|null    $objectSourceRegistry Writable object-source provider registry.
	 * @param RegisterMapperInterface|null $registerMapper       Register mapper for register lookups.
	 * @param IEventDispatcher|null        $eventDispatcher      Announces a delete, soft or permanent, to the object-event listeners.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly ?ObjectSourceRegistry $objectSourceRegistry=null,
		public readonly ?RegisterMapperInterface $registerMapper=null,
		public readonly ?IEventDispatcher $eventDispatcher=null,
	) {
	}//end __construct()
}//end class
