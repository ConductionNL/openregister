<?php

/**
 * Where the sharer views come from: the account that gives them, and the object each one shows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\NotFoundException;
use OCP\Share\IShare;
use Throwable;

/**
 * The openregister account that gives the sharer views, and the object a view's folder belongs to.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class SharerViewSource {

	/**
	 * Constructor.
	 *
	 * @param ManagedFolderRootInterface $folders The openregister account, which gives the views.
	 * @param ObjectReaderInterface      $objects Finds the object a view's folder belongs to.
	 */
	public function __construct(
		private readonly ManagedFolderRootInterface $folders,
		private readonly ObjectReaderInterface $objects,
	) {
	}//end __construct()

	/**
	 * The uid of the account that gives the views, or null when its folder has no owner.
	 *
	 * @return string|null
	 *
	 * @throws Throwable When the folder cannot be resolved.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function owner(): ?string {
		return $this->folders->getOpenRegisterUserFolder()->getOwner()?->getUID();
	}//end owner()

	/**
	 * The object whose folder a view shows, or null when the folder or the object is gone.
	 *
	 * @param IShare $view The view.
	 *
	 * @return ObjectEntity|null
	 *
	 * @throws Throwable When the lookup itself fails.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function objectOf(IShare $view): ?ObjectEntity {
		try {
			$name = $view->getNode()->getName();
		} catch (NotFoundException $e) {
			return null;
		}

		try {
			return $this->objects->find(identifier: $name, _rbac: false, _multitenancy: false);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end objectOf()
}//end class
