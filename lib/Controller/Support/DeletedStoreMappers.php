<?php

/**
 * OpenRegister deleted store mappers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The mappers the deleted objects API reads from.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DeletedStoreMappers {
	/**
	 * Bundle the services.
	 *
	 * @param DeletedStoreObjects $objects The object and register mappers.
	 * @param DeletedStoreTrail   $trail   The audit trail and schema mappers.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function __construct(
		public readonly DeletedStoreObjects $objects,
		public readonly DeletedStoreTrail $trail,
	) {
	}//end __construct()
}//end class
