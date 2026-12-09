<?php

/**
 * OpenRegister party search
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Party\PartySearchInterface;

/**
 * The domain services of the party API.
 *
 * @spec openspec/specs/party-model/spec.md
 */
final class PartySearch {
	/**
	 * Bundle the services.
	 *
	 * @param PartySearchInterface  $search      The capped party query.
	 * @param ObjectAccessInterface $permissions The object-level permission check a party write asks.
	 *
	 * @spec openspec/specs/party-model/spec.md
	 */
	public function __construct(
		public readonly PartySearchInterface $search,
		public readonly ObjectAccessInterface $permissions,
	) {
	}//end __construct()
}//end class
