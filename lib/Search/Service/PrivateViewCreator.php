<?php
/**
 * PrivateViewCreator: Search's answer to PrivateViewCreatorInterface.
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

use OCA\OpenRegister\Kernel\Contracts\PrivateViewCreatorInterface;

/**
 * Saves a private view through the view service.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class PrivateViewCreator implements PrivateViewCreatorInterface {

	/**
	 * Constructor.
	 *
	 * @param ViewService $views Saves the view.
	 */
	public function __construct(
		private readonly ViewService $views,
	) {

	}//end __construct()

	/**
	 * Save a view only its owner sees.
	 *
	 * @param array{name: string, description: string, query: array<string, mixed>} $view  The view's name, its
	 *                                                                                   description and the stored query.
	 * @param string                                                                $owner The user the view belongs to.
	 *
	 * @return int The saved view's id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	#[\Override]
	public function createPrivateView(array $view, string $owner): int {
		$saved = $this->views->create(
			edit: new ViewEdit(
				definition: new ViewDefinition(name: $view['name'], description: $view['description'], query: $view['query']),
				audience: new ViewAudience(owner: $owner)
			)
		);

		return (int) $saved->getId();
	}//end createPrivateView()
}//end class
