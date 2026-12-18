<?php

/**
 * RegisterMapperInterface: the public surface of RegisterMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterListReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterSchemaLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterSlugMapsInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterWriterInterface;

/**
 * Every public method of RegisterMapper, as the union of its five roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface RegisterMapperInterface extends
	RegisterFinderInterface, RegisterListReaderInterface, RegisterWriterInterface,
	RegisterSchemaLinksInterface, RegisterSlugMapsInterface
{
}//end interface
