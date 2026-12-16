<?php

/**
 * ObjectHistoryForReadersInterface: what callers outside the component use of ObjectHistoryForReaders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\Core\ReadableObjectHistoryInterface;
use OCA\OpenRegister\Exception\PurposeRefusedException;

/**
 * The object history page the audit trail endpoints show to readers.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own. `page()` comes from the Core contract
 * ReadableObjectHistoryInterface, which the object API asks.
 */
interface ObjectHistoryForReadersInterface extends ReadableObjectHistoryInterface {
	/**
	 * Run the doelbinding guard for the register and schema a route names, for an administrator's read.
	 *
	 * An administrator's read of one object's history answers that object's data as the object
	 * GET does, so it needs the purpose the object GET needs (#3976). A register or schema that
	 * does not resolve is left to the route, which answers it as it did before.
	 *
	 * @param string $register The register slug, uuid or id from the path.
	 * @param string $schema   The schema slug, uuid or id from the path.
	 *
	 * @return void
	 *
	 * @throws PurposeRefusedException When the schema asks for a purpose and none usable was named.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function enforcePurposeOnRoute(string $register, string $schema): void;
}//end interface
