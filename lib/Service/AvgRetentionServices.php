<?php

/**
 * OpenRegister AVG retention stores
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCP\IDBConnection;

/**
 * The audit trail, activity catalogue and object stores the AVG retention pass reads and writes.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class AvgRetentionServices {
	/**
	 * Bundle the services.
	 *
	 * @param IDBConnection                        $db        DB for audit-trail aggregation.
	 * @param VerwerkingsactiviteitMapperInterface $vrwMapper Catalog reader.
	 * @param ObjectReaderInterface                $objects   Object loader.
	 * @param ObjectWriterInterface                $writer    Stores a stamped object.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly VerwerkingsactiviteitMapperInterface $vrwMapper,
		public readonly ObjectReaderInterface $objects,
		public readonly ObjectWriterInterface $writer,
	) {
	}//end __construct()
}//end class
