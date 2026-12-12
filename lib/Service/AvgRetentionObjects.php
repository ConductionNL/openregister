<?php

/**
 * OpenRegister AvgRetentionObjects
 *
 * How the AVG retention pass loads an overdue object, asks whether it may go, and stores it stamped.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;

/**
 * The object reader, the archival retention guard and the object writer the retention pass erases through, as one readonly bundle.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class AvgRetentionObjects {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectReaderInterface  $objects       Object loader.
	 * @param ArchivalRetentionGuard $archivalGuard Refuses erasure of a held or legally retained record.
	 * @param ObjectWriterInterface  $writer        Stores a stamped object.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public readonly ObjectReaderInterface $objects,
		public readonly ArchivalRetentionGuard $archivalGuard,
		public readonly ObjectWriterInterface $writer,
	) {
	}//end __construct()
}//end class
