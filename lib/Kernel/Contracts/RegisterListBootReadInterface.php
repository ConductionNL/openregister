<?php

/**
 * The Registers page's own list read, carried as initial state on its render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Called by the Registers page render so the page carries the register list
 * its cards show. It lives in the kernel so the page controller can call it
 * without depending on the area that builds the list.
 *
 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
 */
interface RegisterListBootReadInterface {
	/**
	 * Provide the register list as initial state of the current page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
	 */
	public function provide(): void;
}//end interface
