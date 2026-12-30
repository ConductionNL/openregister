<?php

/**
 * What occ openregister:example-set:list reads: the shipped sets and the install record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-list-the-sets-req-exs-008
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordInterface;

/**
 * The shipped example sets and the record of which are installed.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-list-the-sets-req-exs-008
 */
final class ExampleSetListSources {
	/**
	 * Bundle the sources.
	 *
	 * @param ExampleSetCatalogueInterface $catalogue Finds the fragments the enabled apps ship.
	 * @param ExampleSetRecordInterface    $record    Says whether a set is installed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-can-list-the-sets-req-exs-008
	 */
	public function __construct(
		public readonly ExampleSetCatalogueInterface $catalogue,
		public readonly ExampleSetRecordInterface $record,
	) {
	}//end __construct()
}//end class
