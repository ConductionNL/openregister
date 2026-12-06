<?php
/**
 * ViewCreatorInterface: saves a new record view.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Search\Service\ViewEdit;

/**
 * Saves a new record view from its definition and audience.
 *
 * Implemented by \OCA\OpenRegister\Search\Service\ViewService (Search); the base import
 * (Configuration) reaches it only through this contract (ADR-013 Rule 1).
 */
interface ViewCreatorInterface {

	/**
	 * Create a view.
	 *
	 * @param ViewEdit $edit The definition, audience and count alert of the new view.
	 *
	 * @return ViewInterface The saved view.
	 *
	 * @throws \Exception When it cannot be saved.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function create(ViewEdit $edit): ViewInterface;
}//end interface
