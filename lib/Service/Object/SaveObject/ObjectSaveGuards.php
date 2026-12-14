<?php

/**
 * OpenRegister ObjectSaveGuards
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * The access guards and the persist switch of one SaveObject::saveObject() call.
 *
 * The default is a normal write: RBAC and multitenancy apply and the object is persisted.
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Each flag defaults to a normal write.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class ObjectSaveGuards {
	/**
	 * Constructor.
	 *
	 * @param bool $rbac         Whether RBAC checks apply.
	 * @param bool $multitenancy Whether multitenancy filtering applies.
	 * @param bool $persist      Whether the object is persisted (false prepares it only).
	 */
	public function __construct(
		public readonly bool $rbac = true,
		public readonly bool $multitenancy = true,
		public readonly bool $persist = true,
	) {
	}//end __construct()
}//end class
