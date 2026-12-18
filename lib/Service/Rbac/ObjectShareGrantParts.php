<?php

/**
 * The optional grant collaborators of an object's share surface: the share reader,
 * the share-time writer, the holder ceiling and the grant acceptance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The optional grant collaborators of ObjectShareSurface, wired by DI autowiring.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class ObjectShareGrantParts {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectShareReader|null  $shareReader   Reads the shares on the object folder. Null only in legacy fixtures.
	 * @param ShareTimeWriter|null    $shareTimes    Dates a new share in the past. Null only in legacy fixtures.
	 * @param GrantHolderCeiling|null $holderCeiling What a holder of grant_manage may grant. Null refuses every holder grant.
	 * @param GrantAcceptance|null    $acceptance    Accepts a new user or group grant for its recipients. Null leaves it to core.
	 */
	public function __construct(
		public readonly ?ObjectShareReader $shareReader = null,
		public readonly ?ShareTimeWriter $shareTimes = null,
		public readonly ?GrantHolderCeiling $holderCeiling = null,
		public readonly ?GrantAcceptance $acceptance = null,
	) {
	}//end __construct()
}//end class
