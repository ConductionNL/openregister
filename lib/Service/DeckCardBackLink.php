<?php

/**
 * DeckCardBackLink
 *
 * The link from a Deck card's description back to the object it was made for.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/nextcloud-entity-relations/spec.md#scenario-delete-object-with-deck-card-links
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Throwable;

/**
 * Writes the back-link into a new card's description and takes it out again when the object goes.
 *
 * A card made from an object ends its description with `[Object: <uuid>](/apps/openregister/objects/<uuid>)`.
 * When the object is deleted the card stays, but that line would point at nothing, so it is removed
 * through Deck's own CardService, with every other field of the card kept as it was.
 *
 * @spec openspec/specs/nextcloud-entity-relations/spec.md#scenario-delete-object-with-deck-card-links
 */
class DeckCardBackLink {

	/**
	 * Deck's card service, as the container names it.
	 */
	private const CARD_SERVICE = 'OCA\\Deck\\Service\\CardService';

	/**
	 * Reads the card's due date in the form Deck's update takes it.
	 *
	 * @var DeckCardFieldReader
	 */
	private readonly DeckCardFieldReader $cardReader;

	/**
	 * Constructor.
	 *
	 * @param DeckPlatform                $deck    The container Deck's services are resolved from.
	 * @param LinkServiceRuntimeInterface $runtime The logger.
	 */
	public function __construct(
		private readonly DeckPlatform $deck,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
		$this->cardReader = new DeckCardFieldReader(runtime: $this->runtime);
	}//end __construct()

	/**
	 * A description with the back-link to the object added at its end.
	 *
	 * @param string $description The card's own text, possibly empty.
	 * @param string $objectUuid  The object the card is made for.
	 *
	 * @return string The text, a blank line when there is text, then the back-link.
	 *
	 * @spec openspec/specs/nextcloud-entity-relations/spec.md#scenario-delete-object-with-deck-card-links
	 */
	public function appendTo(string $description, string $objectUuid): string {
		if (empty($description) === false) {
			$description .= "\n\n";
		}

		return $description.self::line(objectUuid: $objectUuid);
	}//end appendTo()

	/**
	 * A description without the back-link to the object; any other text stays as it is.
	 *
	 * @param string $description The card's description.
	 * @param string $objectUuid  The deleted object.
	 *
	 * @return string The description without that object's back-link and the blank line before it.
	 *
	 * @spec openspec/specs/nextcloud-entity-relations/spec.md#scenario-delete-object-with-deck-card-links
	 */
	public function removeFrom(string $description, string $objectUuid): string {
		$pattern = '/(?:\r?\n){0,2}'.preg_quote(self::line(objectUuid: $objectUuid), '/').'/';

		return (string) preg_replace($pattern, '', $description);
	}//end removeFrom()

	/**
	 * Remove the object's back-link from one card, through Deck's CardService.
	 *
	 * Best effort: a card Deck cannot find or refuses to update is logged and left, so the
	 * object's deletion and the removal of its link rows go on.
	 *
	 * @param int    $cardId     The Deck card.
	 * @param string $objectUuid The deleted object.
	 *
	 * @return bool True when the card's description was rewritten.
	 *
	 * @spec openspec/specs/nextcloud-entity-relations/spec.md#scenario-delete-object-with-deck-card-links
	 */
	public function removeFromCard(int $cardId, string $objectUuid): bool {
		if ($cardId === 0 || class_exists(self::CARD_SERVICE) === false) {
			return false;
		}

		try {
			return $this->rewrite(cardId: $cardId, objectUuid: $objectUuid);
		} catch (Throwable $e) {
			$this->runtime->logger()->warning(
				'Deck card back-link not removed: '.$e->getMessage(),
				['cardId' => $cardId, 'objectUuid' => $objectUuid]
			);
		}

		return false;
	}//end removeFromCard()

	/**
	 * Rewrite one card's description without the object's back-link, through Deck's CardService.
	 *
	 * @param int    $cardId     The Deck card.
	 * @param string $objectUuid The deleted object.
	 *
	 * @return bool True when the card was updated, false when it held no back-link to the object.
	 */
	private function rewrite(int $cardId, string $objectUuid): bool {
		$cardService = $this->deck->container->get(self::CARD_SERVICE);
		$card        = $cardService->find($cardId);
		$description = (string) $card->getDescription();
		$without     = $this->removeFrom(description: $description, objectUuid: $objectUuid);
		if ($without === $description) {
			return false;
		}

		$cardService->update($cardId, ...$this->cardFields(card: $card, description: $without));
		return true;
	}//end rewrite()

	/**
	 * The arguments of Deck's CardService::update() after the card id: the card's own fields, with the new description.
	 *
	 * @param object $card        The Deck card as Deck's CardService found it.
	 * @param string $description The description to write.
	 *
	 * @return list<mixed> Title, stack, type, owner, description, order, due date, deleted-at and archived.
	 */
	private function cardFields(object $card, string $description): array {
		return [
			(string) $card->getTitle(),
			(int) $card->getStackId(),
			(string) $card->getType(),
			(string) $card->getOwner(),
			$description,
			(int) $card->getOrder(),
			$this->cardReader->extractDueDate(card: $card),
			$card->getDeletedAt(),
			$card->getArchived(),
		];
	}//end cardFields()

	/**
	 * The back-link line itself.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return string The markdown link to the object.
	 */
	private static function line(string $objectUuid): string {
		return '[Object: '.$objectUuid.'](/apps/openregister/objects/'.$objectUuid.')';
	}//end line()
}//end class
