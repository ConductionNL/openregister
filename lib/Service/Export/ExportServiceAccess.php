<?php

/**
 * The access checks ExportService applies to the rows and columns it writes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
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
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;
use OCP\IGroupManager;

/**
 * The admin-group lookup and the property RBAC handler of an export.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportServiceAccess {

	/**
	 * Constructor.
	 *
	 * @param IGroupManager           $groupManager        The group manager.
	 * @param PropertyAccessInterface $propertyRbacHandler The property read rules.
	 * @param RevealInterface         $reveal              The explicit-reveal rules: which values an export masks.
	 */
	public function __construct(
		public readonly IGroupManager $groupManager,
		public readonly PropertyAccessInterface $propertyRbacHandler,
		public readonly RevealInterface $reveal,
	) {
	}//end __construct()
}//end class
