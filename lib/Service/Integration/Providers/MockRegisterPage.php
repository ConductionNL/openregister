<?php

/**
 * The page a mock-register search is asked for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * The page size and the page a search of the mock KvK register is asked for, as given; the register clamps them.
 *
 * @spec openspec/specs/integration-company-lookup/spec.md#requirement-a-company-lookup-without-a-usable-source-reads-the-mock-kvk-register
 */
final class MockRegisterPage {

	/**
	 * Constructor.
	 *
	 * @param int $limit The page size asked for.
	 * @param int $page  The page asked for, from 1.
	 */
	public function __construct(
		public readonly int $limit,
		public readonly int $page
	) {
	}//end __construct()
}//end class
