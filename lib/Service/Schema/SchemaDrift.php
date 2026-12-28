<?php

/**
 * SchemaDrift: the one Core class behind SchemaDriftInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDriftInterface;

/**
 * Lists the changes SchemaDiffService finds between two definitions.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class SchemaDrift implements SchemaDriftInterface {

	/**
	 * Constructor.
	 *
	 * @param SchemaDiffService $diffService The structural diff.
	 */
	public function __construct(
		private readonly SchemaDiffService $diffService,
	) {
	}//end __construct()

	/**
	 * The changes that turn the old definition into the new one; empty when they match.
	 *
	 * @param array<string, mixed> $old Previous definition.
	 * @param array<string, mixed> $new New definition.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function changesBetween(array $old, array $new): array {
		return $this->diffService->diff(old: $old, new: $new)->getChanges();
	}//end changesBetween()
}//end class
