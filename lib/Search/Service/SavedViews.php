<?php
/**
 * SavedViews: the saved views of a user, handed out as values.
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

use OCA\OpenRegister\Kernel\Contracts\Search\SavedView;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedViewsInterface;
use OCA\OpenRegister\Search\Db\View;

/**
 * Reads views through the view service, with its access checks, and turns each into a SavedView.
 *
 * The listing is ViewService::findAll() and the lookup ViewService::findById(),
 * the same view-store reads the calendars make today, so the checks and the
 * failures are unchanged.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class SavedViews implements SavedViewsInterface {

	/**
	 * Wire the view service.
	 *
	 * @param ViewService $views Lists and finds views.
	 */
	public function __construct(
		private readonly ViewService $views,
	) {
	}//end __construct()

	/**
	 * The views a user owns or may see as public.
	 *
	 * @param string $userId The user.
	 *
	 * @return list<SavedView> The views.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function ownedBy(string $userId): array {
		$saved = [];
		foreach ($this->views->findAll(owner: $userId) as $view) {
			$saved[] = self::valueOf(view: $view);
		}

		return $saved;
	}//end ownedBy()

	/**
	 * One view by id or uuid.
	 *
	 * @param string $viewId The view id or uuid.
	 *
	 * @return SavedView The view.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no readable view has this id.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function find(string $viewId): SavedView {
		return self::valueOf(view: $this->views->findById(id: $viewId));
	}//end find()

	/**
	 * The value of one view entity.
	 *
	 * @param View $view The entity.
	 *
	 * @return SavedView The value.
	 */
	private static function valueOf(View $view): SavedView {
		return new SavedView(
			id: (int)$view->getId(),
			uuid: $view->getUuid(),
			name: $view->getName(),
			presentation: $view->getPresentation()
		);
	}//end valueOf()
}//end class
