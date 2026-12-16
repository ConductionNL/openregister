<?php

/**
 * Core port: opening a read-only DBAL connection for a database source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use Doctrine\DBAL\Connection;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;

/**
 * What a caller outside Core uses of the DBAL connection factory.
 *
 * Implemented by Service/Dbal/DbalConnectionFactory, bound as the same shared
 * instance as Service/Dbal/DbalConnectionFactoryInterface (which extends it).
 */
interface DbalConnectionsInterface {

	/**
	 * Open (or reuse) the read-only connection of a `type: database` source.
	 *
	 * @param SourceInterface $source The database source.
	 *
	 * @return Connection The source's connection.
	 *
	 * @throws \RuntimeException When the source cannot be connected (fails closed).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function getConnection(SourceInterface $source): Connection;
}//end interface
