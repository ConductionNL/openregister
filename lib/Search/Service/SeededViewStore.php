<?php
/**
 * SeededViewStore: the saved-view writes an example set makes, through the view service and mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Search\SeededViewStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use Psr\Container\ContainerInterface;

/**
 * Hands each seeded-view write to the view service or the view mapper, as the example set did itself.
 *
 * Both are resolved on first use, as before, so building the example-set engine does not
 * build the view store.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
final class SeededViewStore implements SeededViewStoreInterface {

	/**
	 * Wire the container.
	 *
	 * @param ContainerInterface $container Hands out the view service and mapper on first use.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Create a view from an edit and give it this uuid.
	 *
	 * @param ViewEdit $edit The view's definition, audience and alert.
	 * @param string   $uuid The uuid the view keeps.
	 *
	 * @return ViewInterface The stored view.

	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function createWithUuid(ViewEdit $edit, string $uuid): ViewInterface {
		$view = $this->service()->create(edit: $edit);
		$view->setUuid($uuid);
		return $this->mapper()->update($view);
	}//end createWithUuid()

	/**
	 * Revise a stored view to an edit.
	 *
	 * @param string   $id   The view's id or uuid.
	 * @param ViewEdit $edit The view's definition, audience and alert.
	 *
	 * @return ViewInterface The revised view.

	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function revise(string $id, ViewEdit $edit): ViewInterface {
		return $this->service()->revise(id: $id, edit: $edit);
	}//end revise()

	/**
	 * The stored view with this id or uuid, without access checks.
	 *
	 * @param string $id The view's id or uuid.
	 *
	 * @return ViewInterface The view.

	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function findUnscoped(string $id): ViewInterface {
		return $this->mapper()->find(id: $id, _rbac: false, _multitenancy: false);
	}//end findUnscoped()

	/**
	 * Delete a stored view.
	 *
	 * @param ViewInterface $view A view this store handed out.
	 *
	 * @return ViewInterface The deleted view.

	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-views-a-set-wrote
	 */
	public function delete(ViewInterface $view): ViewInterface {
		if ($view instanceof View === false) {
			throw new \InvalidArgumentException('Only a stored view can be deleted.');
		}

		return $this->mapper()->delete($view);
	}//end delete()

	/**
	 * The view service.
	 *
	 * @return ViewService
	 */
	private function service(): ViewService {
		return $this->container->get(ViewService::class);
	}//end service()

	/**
	 * The view mapper.
	 *
	 * @return ViewMapperInterface
	 */
	private function mapper(): ViewMapperInterface {
		return $this->container->get(ViewMapperInterface::class);
	}//end mapper()
}//end class
