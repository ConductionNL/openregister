<?php

/**
 * One share to make on an object's folder: the object and the kind of share.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * What {@see ObjectSharingService} is asked to share on an object's folder.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class FolderShareAsk {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity    $object The object, which the caller may share.
	 * @param FolderShareKind $kind   The core share type and the permissions the share will carry.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly FolderShareKind $kind,
	) {
	}//end __construct()
}//end class
