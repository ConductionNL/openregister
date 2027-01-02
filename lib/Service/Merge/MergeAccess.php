<?php

/**
 * OpenRegister MergeAccess
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;

/**
 * The object read and write path and the field-level security a merge goes
 * through, the part of MergeService that decides what the caller may read and
 * change.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
final readonly class MergeAccess {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface    $objectService Object read/write path (RBAC + tenant scoped).
	 * @param PropertyRbacHandlerInterface $propertyRbac  Field-level security, to refuse a merge the caller cannot fully see.
	 */
	public function __construct(
		public ObjectOperationsInterface $objectService,
		public PropertyRbacHandlerInterface $propertyRbac,
	) {
	}//end __construct()
}//end class
