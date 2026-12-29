<?php

/**
 * What a configuration export reads beyond its register stores: the mappings and the flows.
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

use OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;

/**
 * The mappings and flows a configuration export carries next to its schemas, registers and objects.
 */
final class ExportHandlerLinked {
	/**
	 * Constructor.
	 *
	 * @param MappingLookupInterface             $mappings The mappings, through the Integrations port.
	 * @param ConfigurationFlowTransferInterface $flows    Exports a configuration's flows.
	 */
	public function __construct(
		public readonly MappingLookupInterface $mappings,
		public readonly ConfigurationFlowTransferInterface $flows,
	) {
	}//end __construct()
}//end class
