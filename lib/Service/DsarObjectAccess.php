<?php

/**
 * OpenRegister DsarObjectAccess
 *
 * How a subject access request loads the objects it found and stores an erased or rectified one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;

/**
 * How a subject access request loads the objects it found and stores an erased or rectified one.
 *
 * {@see DsarStores} takes this bundle, so its constructor stays within the unit interfacing bound.
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */
final readonly class DsarObjectAccess {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ObjectReaderInterface $objects Loads found objects.
	 * @param ObjectWriterInterface $writer  Stores an erased or rectified object.
	 */
	public function __construct(
		public ObjectReaderInterface $objects,
		public ObjectWriterInterface $writer,
	) {
	}//end __construct()
}//end class
