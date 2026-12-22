<?php

/**
 * OpenRegister DeckLinksController services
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

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\DeckPlacement;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\CardDraft;
use OCA\OpenRegister\Service\DeckLinkServiceInterface;
use OCP\IRequest;

/**
 * The collaborators of DeckLinksController, wired by DI autowiring.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class DeckLinksControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param DeckLinkServiceInterface $deckLinkService Backing service.
	 * @param ObjectOperationsInterface $objectService OR object resolver.
	 * @param AppSettingsInterface $settingsService Settings service for sticky default.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function __construct(
		public readonly DeckLinkServiceInterface $deckLinkService,
		public readonly ObjectOperationsInterface $objectService,
		public readonly AppSettingsInterface $settingsService,
	) {
	}//end __construct()

	/**
	 * The board and stack the request body names; 0 for one it leaves out.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return DeckPlacement The placement.
	 *
	 * @spec openspec/changes/nextcloud-entity-relations/tasks.md#deck-card-relations
	 */
	public function placementFrom(IRequest $request): DeckPlacement {
		return new DeckPlacement(
			boardId: (int)$request->getParam('boardId', 0),
			stackId: (int)$request->getParam('stackId', 0)
		);
	}//end placementFrom()

	/**
	 * The card to create: the body's title and the place, with its optional description and due date.
	 *
	 * @param IRequest      $request   The request.
	 * @param DeckPlacement $placement The board and stack.
	 *
	 * @return CardDraft The draft.
	 *
	 * @spec openspec/changes/nextcloud-entity-relations/tasks.md#deck-card-relations
	 */
	public function cardDraftFrom(IRequest $request, DeckPlacement $placement): CardDraft {
		return (new CardDraft(title: (string)$request->getParam('title', ''), stackId: $placement->stackId))
			->onBoard(boardId: $placement->boardId)
			->withDetails(
				description: self::optionalParam(request: $request, name: 'description'),
				duedate: self::optionalParam(request: $request, name: 'duedate')
			);
	}//end cardDraftFrom()

	/**
	 * AD-1: persist the sticky schema-level default under every name the schema is read by.
	 *
	 * @param list<string>  $schemaKeys The names the schema is read by.
	 * @param DeckPlacement $placement  The board and stack the card went to.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/nextcloud-entity-relations/tasks.md#deck-card-relations
	 */
	public function rememberPlacement(array $schemaKeys, DeckPlacement $placement): void {
		foreach ($schemaKeys as $schemaKey) {
			$this->settingsService->setDeckDefault(schemaSlug: $schemaKey, placement: $placement);
		}
	}//end rememberPlacement()

	/**
	 * A body parameter as a string, or null when it is absent.
	 *
	 * @param IRequest $request The request.
	 * @param string   $name    The parameter.
	 *
	 * @return string|null The value.
	 */
	private static function optionalParam(IRequest $request, string $name): ?string {
		$value = $request->getParam($name);
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end optionalParam()
}//end class
