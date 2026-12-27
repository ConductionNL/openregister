<?php
/**
 * ObjectLinkSeeds: the object link seeds port over the email, Deck, Talk and calendar link mappers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\CalendarLink;
use OCA\OpenRegister\Db\CalendarLinkMapperInterface;
use OCA\OpenRegister\Db\DeckLink;
use OCA\OpenRegister\Db\DeckLinkMapperInterface;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Db\TalkLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectLinkSeedsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Builds link entities from fields and stores, checks and deletes them.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
final class ObjectLinkSeeds implements ObjectLinkSeedsInterface {

	/**
	 * Constructor.
	 *
	 * @param EmailLinkMapperInterface    $emails    The email links.
	 * @param DeckLinkMapperInterface     $decks     The Deck card links.
	 * @param TalkLinkMapperInterface     $talks     The Talk conversation links.
	 * @param CalendarLinkMapperInterface $calendars The calendar event links.
	 */
	public function __construct(
		private readonly EmailLinkMapperInterface $emails,
		private readonly DeckLinkMapperInterface $decks,
		private readonly TalkLinkMapperInterface $talks,
		private readonly CalendarLinkMapperInterface $calendars,
	) {
	}//end __construct()

	/**
	 * Store a link from its fields; a Talk link that already joins the object and the room is reused.
	 *
	 * @param string               $kind   One of KINDS.
	 * @param array<string, mixed> $fields The link's fields, by property name.
	 *
	 * @return string The link's row id.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Entity::fromParams() is the entity's own factory.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function seed(string $kind, array $fields): string {
		$saved = match ($kind) {
			'email' => $this->emails->insert(EmailLink::fromParams($fields)),
			'deck' => $this->decks->insert(DeckLink::fromParams($fields)),
			'talk' => $this->talks->findByObjectAndRoom((string) $fields['objectUuid'], (string) $fields['roomToken'])
				?? $this->talks->insert(TalkLink::fromParams($fields)),
			'calendar' => $this->calendars->insert(CalendarLink::fromParams($fields)),
			default => throw new InvalidArgumentException('Unknown link kind "'.$kind.'"'),
		};

		return (string) $saved->getId();
	}//end seed()

	/**
	 * Whether a link is still there.
	 *
	 * @param string $kind   One of KINDS.
	 * @param string $linkId The link key.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function isSeeded(string $kind, string $linkId): bool {
		if ($kind === 'talk') {
			[$object, $room] = self::pair(linkId: $linkId);
			return $this->talks->findByObjectAndRoom($object, $room) !== null;
		}

		if ($kind !== 'email' && $kind !== 'deck') {
			throw new InvalidArgumentException('A "'.$kind.'" link cannot be checked by its key');
		}

		try {
			$this->byId(kind: $kind, linkId: $linkId);
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end isSeeded()

	/**
	 * Remove a link by its row id, or every link of an object to a card, room or event by the pair.
	 *
	 * @param string $kind   One of KINDS.
	 * @param string $linkId The link key.
	 *
	 * @return bool True when a link was removed.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function unseed(string $kind, string $linkId): bool {
		if (in_array($kind, self::KINDS, true) === false) {
			throw new InvalidArgumentException('Unknown link kind "'.$kind.'"');
		}

		if (str_contains($linkId, '/') === true) {
			return $this->unseedPair(kind: $kind, linkId: $linkId);
		}

		return $this->unseedRow(kind: $kind, linkId: $linkId);
	}//end unseed()

	/**
	 * Remove a deck, talk or calendar link named by its object and the linked card, room or event.
	 *
	 * @param string $kind   The link kind.
	 * @param string $linkId `<object uuid>/<card id, room token or event uid>`.
	 *
	 * @return bool Whether a link was removed.
	 *
	 * @throws InvalidArgumentException When the kind is removed by its row id.
	 */
	private function unseedPair(string $kind, string $linkId): bool {
		[$object, $other] = self::pair(linkId: $linkId);
		return match ($kind) {
			'deck' => $this->decks->deleteByObjectAndCard(objectUuid: $object, cardId: (int) $other),
			'talk' => $this->talks->deleteByObjectAndRoom(objectUuid: $object, roomToken: $other),
			'calendar' => $this->calendars->deleteByObjectAndEvent(objectUuid: $object, eventUid: $other),
			default => throw new InvalidArgumentException('An "'.$kind.'" link is removed by its row id'),
		} > 0;
	}//end unseedPair()

	/**
	 * Remove an email or deck link by its row id.
	 *
	 * @param string $kind   The link kind.
	 * @param string $linkId The link's row id.
	 *
	 * @return bool False when there is no such link.
	 */
	private function unseedRow(string $kind, string $linkId): bool {
		try {
			$link = $this->byId(kind: $kind, linkId: $linkId);
		} catch (DoesNotExistException) {
			return false;
		}

		match ($kind) {
			'email' => $this->emails->delete($link),
			default => $this->decks->delete($link),
		};

		return true;
	}//end unseedRow()

	/**
	 * The email or Deck link with this row id.
	 *
	 * @param string $kind   `email` or `deck`.
	 * @param string $linkId The row id.
	 *
	 * @return EmailLink|DeckLink
	 *
	 * @throws DoesNotExistException When there is none.
	 */
	private function byId(string $kind, string $linkId): EmailLink|DeckLink {
		return match ($kind) {
			'email' => $this->emails->find((int) $linkId),
			'deck' => $this->decks->find((int) $linkId),
			default => throw new InvalidArgumentException('A "'.$kind.'" link is removed by its object and target'),
		};
	}//end byId()

	/**
	 * The object uuid and the card id, room token or event uid of a pair key.
	 *
	 * @param string $linkId `<object uuid>/<other>`.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function pair(string $linkId): array {
		$parts = explode('/', $linkId, 2);
		if (count($parts) !== 2) {
			throw new InvalidArgumentException('Not an object/target link key: "'.$linkId.'"');
		}

		return [$parts[0], $parts[1]];
	}//end pair()
}//end class
