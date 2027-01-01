<?php

/**
 * LinkServiceRuntimeInterface: what the link services ask of their shared runtime.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCP\App\IAppManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The app manager, the user session, the signed-in user's id and the logger that every link service shares.
 * The link services type against this, so the runtime class is named by its binding only.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
interface LinkServiceRuntimeInterface {

	/**
	 * The app manager, to ask whether the linked app is installed and enabled.
	 *
	 * @return IAppManager The app manager.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function appManager(): IAppManager;

	/**
	 * The user session.
	 *
	 * @return IUserSession The session.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function userSession(): IUserSession;

	/**
	 * The signed-in user's id.
	 *
	 * @return string The uid.
	 *
	 * @throws Exception With code 401 when nobody is signed in.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function requireUid(): string;

	/**
	 * The logger.
	 *
	 * @return LoggerInterface The logger.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function logger(): LoggerInterface;
}//end interface
