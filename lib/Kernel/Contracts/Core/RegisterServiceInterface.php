<?php

/**
 * RegisterServiceInterface: the part of RegisterService that the registers controller and the MCP register tools use.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The methods of RegisterService that callers outside its component use.
 * Callers depend on this interface, not on the class.
 *
 * The union of three role interfaces; a caller that needs one role can depend on that role alone.
 */
interface RegisterServiceInterface extends
	RegisterServiceReaderInterface,
	RegisterServiceListInterface,
	RegisterServiceWriterInterface {
}//end interface
