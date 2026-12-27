<?php

/**
 * The stores a migration re-points tasks and streams in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowStreamMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;

/**
 * The task and stream stores a migration re-points; either may be absent.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
 */
final class FlowRunMigrationStores {

	/**
	 * Constructor.
	 *
	 * @param TaskMapper|null                $tasks   The open tasks a run raised.
	 * @param FlowStreamMapperInterface|null $streams The run's streams.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	public function __construct(
		public readonly ?TaskMapper $tasks=null,
		public readonly ?FlowStreamMapperInterface $streams=null,
	) {
	}//end __construct()
}//end class
