<?php

/**
 * The Nextcloud share surface an object's grants live on: its folder, core's share manager, the share reader and the share-time writer.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCP\Share\IManager;

/**
 * The share collaborators of ObjectSharingService, wired by DI autowiring.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class ObjectShareSurface {
	/**
	 * Reads the shares on the object folder. Null only in legacy fixtures.
	 *
	 * @var ObjectShareReader|null
	 */
	public readonly ?ObjectShareReader $shareReader;

	/**
	 * Dates a new share in the past. Null only in legacy fixtures.
	 *
	 * @var ShareTimeWriter|null
	 */
	public readonly ?ShareTimeWriter $shareTimes;

	/**
	 * What a holder of grant_manage may grant. Null refuses every holder grant.
	 *
	 * @var GrantHolderCeiling|null
	 */
	public readonly ?GrantHolderCeiling $holderCeiling;

	/**
	 * Accepts a new user or group grant for its recipients. Null leaves it to core.
	 *
	 * @var GrantAcceptance|null
	 */
	public readonly ?GrantAcceptance $acceptance;

	/**
	 * Bundle the services.
	 *
	 * @param ObjectFolderLookupInterface $folders      Resolves an object's NC folder.
	 * @param IManager                    $shareManager Core share manager.
	 * @param SharerFolderAccess          $sharerAccess Gives the sharer a view of the folder.
	 * @param ObjectShareGrantParts       $grants       The share reader, the share-time writer, the holder ceiling
	 *                                                  and the grant acceptance; each may be null.
	 */
	public function __construct(
		public readonly ObjectFolderLookupInterface $folders,
		public readonly IManager $shareManager,
		public readonly SharerFolderAccess $sharerAccess,
		ObjectShareGrantParts $grants=new ObjectShareGrantParts(),
	) {
		$this->adoptGrants(grants: $grants);
	}//end __construct()

	/**
	 * Take the optional grant collaborators from their bundle.
	 *
	 * @param ObjectShareGrantParts $grants The share reader, share-time writer, holder ceiling and grant acceptance.
	 *
	 * @return void
	 */
	private function adoptGrants(ObjectShareGrantParts $grants): void {
		$this->shareReader   = $grants->shareReader;
		$this->shareTimes    = $grants->shareTimes;
		$this->holderCeiling = $grants->holderCeiling;
		$this->acceptance    = $grants->acceptance;
	}//end adoptGrants()
}//end class
