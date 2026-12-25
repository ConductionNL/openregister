<?php

/**
 * UnifiedSearchProviders: the unified search providers Search registers, by class name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

/**
 * The class names of the unified search providers Search registers, for callers
 * outside Search that only name them (the platform integration catalogue).
 *
 * A literal, not `= ObjectsProvider::class`, so a caller names no Search class;
 * a unit test pins it equal to the provider's class.
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-the-instance-publishes-a-capability-block-with-one-block-per-claiming-app-req-pca-001
 */
final class UnifiedSearchProviders {

	/**
	 * The provider that finds objects in Nextcloud's unified search.
	 *
	 * @var string The provider's class name, as a literal (see the class docblock).
	 */
	public const OBJECTS = \OCA\OpenRegister\Search\ObjectsProvider::class;

	/**
	 * Not instantiated: a holder of constants.
	 */
	private function __construct() {
	}//end __construct()
}//end class
