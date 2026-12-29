<?php

/**
 * How a configuration export is scoped to its caller: the readable projection and the declared groups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredGroupCollectorInterface;

/**
 * What projects exported objects to what the caller may read, and what reads the group ids the export declares.
 * Either may be absent: then objects are exported as read and no scope map is written.
 */
final class ExportHandlerScoping {
	/**
	 * Constructor.
	 *
	 * @param ReadableExportObjects|null           $readableObjects Projects exported objects to what the caller may read.
	 * @param DeclaredGroupCollectorInterface|null $groupCollector  Reads the group ids the export declares; null exports no scope map.
	 */
	public function __construct(
		public readonly ?ReadableExportObjects $readableObjects = null,
		public readonly ?DeclaredGroupCollectorInterface $groupCollector = null,
	) {
	}//end __construct()
}//end class
