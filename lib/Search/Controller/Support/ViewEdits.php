<?php

/**
 * ViewEdits
 *
 * Builds the edit a saved-view write stores.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Search\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;

/**
 * Turns a request body into the edit of a create, a full update or a patch.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewEdits {

	/**
	 * Constructor.
	 *
	 * @param ViewAlertsInterface $alerts Reads the count alert a request body declares.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function __construct(
		private readonly ViewAlertsInterface $alerts,
	) {
	}//end __construct()

	/**
	 * The edit a create or full update writes: every field from the body, absent ones at their defaults.
	 *
	 * @param ViewPatch $write The request body.
	 * @param string    $owner The view's owner.
	 *
	 * @return ViewEdit The edit to save.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function full(ViewPatch $write, string $owner): ViewEdit {
		$definition = new ViewDefinition(
			name: $write->data['name'],
			description: $write->data['description'] ?? '',
			query: $write->query(),
			presentation: $write->presentation()
		);
		$audience   = new ViewAudience(
			owner: $owner,
			isPublic: $write->data['isPublic'] ?? false,
			isDefault: $write->data['isDefault'] ?? false,
			sharedWith: $write->shares()
		);

		return new ViewEdit(definition: $definition, audience: $audience, alert: $this->alerts->declaredIn(body: $write->data));
	}//end full()

	/**
	 * The edit a patch writes: the fields the body names over the stored view.
	 *
	 * @param ViewPatch      $patch      The stored view and the request body.
	 * @param ViewDefinition $definition What the view searches for and how it shows it.
	 *
	 * @return ViewEdit The edit to save.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function patched(ViewPatch $patch, ViewDefinition $definition): ViewEdit {
		$view = $patch->view;
		$data = $patch->data;

		return new ViewEdit(
			definition: $definition,
			audience: new ViewAudience(
				owner: $view->getOwner(),
				isPublic: $data['isPublic'] ?? $view->getIsPublic(),
				isDefault: $data['isDefault'] ?? $view->getIsDefault(),
				sharedWith: $patch->shares()
			),
			favoredBy: $data['favoredBy'] ?? $view->getFavoredBy(),
			alert: $this->alerts->declaredIn(body: $data)
		);
	}//end patched()

	/**
	 * The definition a patch writes: the body's name, description, query and presentation over the stored ones.
	 *
	 * @param ViewPatch $patch The stored view and the request body.
	 *
	 * @return ViewDefinition The definition to save.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function patchedDefinition(ViewPatch $patch): ViewDefinition {
		$view = $patch->view;
		$data = $patch->data;

		return new ViewDefinition(
			name: $data['name'] ?? $view->getName() ?? '',
			description: $data['description'] ?? $view->getDescription() ?? '',
			query: $patch->query() ?? ($view->getQuery() ?? []),
			presentation: $patch->presentation() ?? $view->getPresentation()
		);
	}//end patchedDefinition()
}//end class
