<?php

/**
 * The mappers the record import endpoint finds its target register and schema through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * Bundles the register and schema mappers that resolve where an import writes.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportTargets {

	/**
	 * Bundle the mappers.
	 *
	 * @param RegisterMapperInterface $registers Finds the target register.
	 * @param SchemaMapperInterface   $schemas   Finds the target schema.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registers,
		public readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()
}//end class
