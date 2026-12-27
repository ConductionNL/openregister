<?php
/**
 * PersonalViewRestorer: Search's answer to PersonalViewRestoreInterface.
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

use OCA\OpenRegister\Kernel\Contracts\PersonalViewRestoreInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;

/**
 * Stores a restored view as a private view of its owner.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalViewRestorer implements PersonalViewRestoreInterface {

	/**
	 * Constructor.
	 *
	 * @param ViewMapperInterface $views Stores the view.
	 */
	public function __construct(
		private readonly ViewMapperInterface $views,
	) {
	}//end __construct()

	/**
	 * Store a private view for the owner.
	 *
	 * @param string               $name         The view's name.
	 * @param string|null          $description  The view's description.
	 * @param bool                 $isDefault    Whether it is the owner's default view.
	 * @param array<string, mixed> $query        The stored query.
	 * @param array<mixed>|null    $presentation How the view is shown.
	 * @param string               $owner        The user the view belongs to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function restoreView(string $name, ?string $description, bool $isDefault, array $query, ?array $presentation, string $owner): void {
		$view = new View();
		$view->setName($name);
		$view->setDescription($description);
		$view->setOwner($owner);
		$view->setIsPublic(false);
		$view->setIsDefault($isDefault);
		$view->setQuery($query);
		$view->setPresentation($presentation);
		$this->views->insert($view);
	}//end restoreView()
}//end class
