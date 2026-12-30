<?php

/**
 * LinkedEntityEnricher
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service\Object;

use OCP\Comments\IComment;
use OCP\Comments\ICommentsManager;
use OCP\IDBConnection;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Enriches linked entity IDs into full objects at read time.
 *
 * Follows the same pattern as RenderObject::renderFiles() — resolves IDs from
 * metadata columns into display objects using Nextcloud's native APIs.
 *
 * Raw-SQL note: each enrich*() helper queries a cross-app table (Mail,
 * Contacts/CardDAV, Calendar/CalDAV, Talk, Deck) whose schema is owned by the
 * other app, not openregister. Nextcloud's QueryBuilder substitutes the
 * `*PREFIX*` placeholder for the instance's table prefix; the literal `oc_`
 * prefix is used here because these are foreign tables read by name. All
 * statements use parameter binding and standard SQL that is MariaDB / MySQL /
 * PostgreSQL compatible.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Enrichment requires multiple NC APIs
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)    Enricher methods dispatched via ENRICHER_MAP lookup
 */
class LinkedEntityEnricher {
	/**
	 * Map of linked type names to enricher methods.
	 */
	/**
	 * The most enriched entries kept at once.
	 */
	private const MEMO_LIMIT = 256;

	private const ENRICHER_MAP = [
		'_mail' => 'enrichMail',
		'_contacts' => 'enrichContacts',
		'_notes' => 'enrichNotes',
		'_todos' => 'enrichTodos',
		'_calendar' => 'enrichCalendar',
		'_talk' => 'enrichTalk',
		'_deck' => 'enrichDeck',
	];

	/**
	 * Raw SQL on foreign app tables (see class docblock), one query per linked type.
	 */
	private const MAIL_SQL = 'SELECT subject, `from` AS sender, sent_at FROM *PREFIX*mail_messages WHERE id = ? LIMIT 1';

	private const CONTACT_SQL = 'SELECT carddata FROM *PREFIX*cards WHERE uid = ? LIMIT 1';

	private const CALENDAR_SQL = 'SELECT calendardata FROM *PREFIX*calendarobjects WHERE calendarid = ? AND uid = ? LIMIT 1';

	private const TALK_SQL = 'SELECT name, type FROM *PREFIX*talk_rooms WHERE token = ? LIMIT 1';

	private const DECK_SQL = 'SELECT c.title, b.title AS board_title, s.title AS stack_title
                         FROM *PREFIX*deck_cards c
                         JOIN *PREFIX*deck_stacks s ON c.stack_id = s.id
                         JOIN *PREFIX*deck_boards b ON s.board_id = b.id
                         WHERE c.id = ? AND b.id = ?
                         LIMIT 1';

	/**
	 * The entries enriched so far in this request, by type and id.
	 *
	 * @var array<string, array>
	 */
	private array $entries = [];

	/**
	 * Constructor for LinkedEntityEnricher.
	 *
	 * @param IDBConnection $db Database connection for Mail app queries
	 * @param ICommentsManager $commentsManager Comments manager for notes
	 * @param IUserManager $userManager User manager for resolving display names
	 * @param LoggerInterface $logger Logger
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ICommentsManager $commentsManager,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Enrich linked entity IDs for the requested _extend types.
	 *
	 * @param array $objectData The serialized object data (from jsonSerialize)
	 * @param array $extend The _extend parameters (e.g., ['_mail' => '1', '_contacts' => '1'])
	 *
	 * @return array The object data with enriched linked entities
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function enrich(array $objectData, array $extend): array {
		foreach (self::ENRICHER_MAP as $key => $method) {
			if (isset($extend[$key]) === false) {
				continue;
			}

			$ids = $objectData[$key] ?? [];
			if (empty($ids) === true || is_array($ids) === false) {
				continue;
			}

			$objectData[$key] = $this->$method($ids);
		}

		return $objectData;
	}//end enrich()

	/**
	 * Enrich mail IDs to full mail objects.
	 *
	 * ID format: "{accountId}/{messageId}"
	 *
	 * @param array $ids Array of mail IDs
	 *
	 * @return array Array of enriched mail objects
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichMail(array $ids): array {
		return $this->enrichEach(lookup: new LinkedEntryLookup(type: 'mail', build: $this->mailEntry(...)), ids: $ids);
	}//end enrichMail()

	/**
	 * Enrich contact UIDs to full contact objects.
	 *
	 * @param array $ids Array of contact UIDs
	 *
	 * @return array Array of enriched contact objects
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichContacts(array $ids): array {
		return $this->enrichEach(lookup: new LinkedEntryLookup(type: 'contact', build: $this->contactEntry(...)), ids: $ids);
	}//end enrichContacts()

	/**
	 * Enrich note IDs to full note objects via ICommentsManager.
	 *
	 * @param array $ids Array of comment IDs
	 *
	 * @return array Array of enriched note objects
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichNotes(array $ids): array {
		return $this->enrichEach(lookup: new LinkedEntryLookup(type: 'note', build: $this->noteEntry(...)), ids: $ids);
	}//end enrichNotes()

	/**
	 * Enrich todo UIDs to full todo objects.
	 *
	 * ID format: "{calendarId}/{uid}"
	 *
	 * @param array $ids Array of todo IDs
	 *
	 * @return array Array of enriched todo objects
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichTodos(array $ids): array {
		return $this->enrichEach(lookup: new LinkedEntryLookup(type: 'todo', build: $this->todoEntry(...)), ids: $ids);
	}//end enrichTodos()

	/**
	 * Enrich calendar event UIDs to full event objects.
	 *
	 * ID format: "{calendarId}/{uid}"
	 *
	 * @param array $ids Array of calendar event IDs
	 *
	 * @return array Array of enriched event objects
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichCalendar(array $ids): array {
		return $this->enrichEach(lookup: new LinkedEntryLookup(type: 'event', build: $this->eventEntry(...)), ids: $ids);
	}//end enrichCalendar()

	/**
	 * The iCalendar text of a `{calendarId}/{uid}` id, or null when the id is
	 * malformed, the object is absent or the lookup fails.
	 *
	 * @param string $id The calendar object id
	 *
	 * @return string|null
	 */
	private function calendarData(string $id): ?string {
		$parts = explode('/', $id, 2);
		if (count(value: $parts) !== 2) {
			return null;
		}

		$row = $this->lookup(id: $id, query: new LinkedEntityQuery(sql: self::CALENDAR_SQL, params: [(int)$parts[0], $parts[1]]));
		if ($row === false) {
			return null;
		}

		return ($row['calendardata'] ?? '');
	}//end calendarData()

	/**
	 * Enrich Talk conversation tokens to full conversation objects.
	 *
	 * @param array $ids Array of Talk tokens
	 *
	 * @return array Array of enriched Talk objects
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichTalk(array $ids): array {
		return $this->enrichEach(lookup: new LinkedEntryLookup(type: 'talk', build: $this->talkEntry(...)), ids: $ids);
	}//end enrichTalk()

	/**
	 * Enrich Deck card IDs to full card objects.
	 *
	 * ID format: "{boardId}/{cardId}"
	 *
	 * @param array $ids Array of Deck card IDs
	 *
	 * @return array Array of enriched Deck objects
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichDeck(array $ids): array {
		return $this->enrichEach(lookup: new LinkedEntryLookup(type: 'deck', build: $this->deckEntry(...)), ids: $ids);
	}//end enrichDeck()

	/**
	 * Enrich every id with one entry builder, as a list in id order.
	 *
	 * An id already enriched in this request is not looked up again: a list page
	 * names the same few mails, contacts or notes on many rows. The memo starts
	 * over after MEMO_LIMIT entries, so a long-running process neither grows it
	 * nor keeps an entry for long.
	 *
	 * @param LinkedEntryLookup $lookup The linked type, part of the memo key, and how to build one entry.
	 * @param array             $ids    The linked ids.
	 *
	 * @return array The enriched entries.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function enrichEach(LinkedEntryLookup $lookup, array $ids): array {
		$results = [];
		foreach ($ids as $id) {
			$key = $lookup->key(id: $id);
			if (array_key_exists($key, $this->entries) === false) {
				$this->remember(key: $key, entry: $lookup->entry(id: $id));
			}

			$results[] = $this->entries[$key];
		}

		return $results;
	}//end enrichEach()

	/**
	 * Keep one enriched entry for the rest of the request.
	 *
	 * @param string $key   The type and id.
	 * @param array  $entry The enriched entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function remember(string $key, array $entry): void {
		if (count($this->entries) >= self::MEMO_LIMIT) {
			$this->entries = [];
		}

		$this->entries[$key] = $entry;
	}//end remember()

	/**
	 * Run one foreign-table query and fetch its first row.
	 *
	 * @param mixed             $id    The linked id, for the failure log.
	 * @param LinkedEntityQuery $query The query, its parameters and its failure line.
	 *
	 * @return mixed The row, or false when there is none or the query failed.
	 */
	private function lookup(mixed $id, LinkedEntityQuery $query): mixed {
		try {
			$stmt = $this->db->prepare($query->sql);
			$stmt->execute($query->params);
			return $stmt->fetch();
		} catch (\Exception $e) {
			if ($query->failure !== null) {
				$this->logger->debug($query->failure, ['id' => $id, 'error' => $e->getMessage()]);
			}

			return false;
		}
	}//end lookup()

	/**
	 * The entry of one mail id, format "{accountId}/{messageId}".
	 *
	 * @param mixed $id The mail id.
	 *
	 * @return array The mail entry, or the not-found entry.
	 */
	private function mailEntry(mixed $id): array {
		$parts = explode('/', $id, 2);
		if (count(value: $parts) !== 2) {
			return $this->notFoundResult(id: $id);
		}

		$row = $this->lookup(id: $id, query: self::mailQuery(messageId: $parts[1]));
		if ($row === false) {
			return $this->notFoundResult(id: $id);
		}

		return ['id' => $id, 'subject' => $row['subject'] ?? '', 'sender' => $row['sender'] ?? '', 'date' => $row['sent_at'] ?? null];
	}//end mailEntry()

	/**
	 * The lookup of one Mail message.
	 *
	 * @param string $messageId The message id part of the linked id.
	 *
	 * @return LinkedEntityQuery
	 */
	private static function mailQuery(string $messageId): LinkedEntityQuery {
		return new LinkedEntityQuery(
			sql: self::MAIL_SQL,
			params: [(int)$messageId],
			failure: '[LinkedEntityEnricher] Mail enrichment failed'
		);
	}//end mailQuery()

	/**
	 * The entry of one contact UID, read from its minimal vCard data.
	 *
	 * @param mixed $id The contact UID.
	 *
	 * @return array The contact entry, or the not-found entry.
	 */
	private function contactEntry(mixed $id): array {
		$query = new LinkedEntityQuery(
			sql: self::CONTACT_SQL,
			params: [$id],
			failure: '[LinkedEntityEnricher] Contact enrichment failed'
		);
		$row = $this->lookup(id: $id, query: $query);
		if ($row === false) {
			return $this->notFoundResult(id: $id);
		}

		$carddata = $row['carddata'] ?? '';
		$name     = $this->extractVcardField(carddata: $carddata, field: 'FN');

		return ['id' => $id, 'name' => $name ?? $id, 'email' => $this->extractVcardField(carddata: $carddata, field: 'EMAIL')];
	}//end contactEntry()

	/**
	 * The entry of one note (comment) id, via ICommentsManager.
	 *
	 * @param mixed $id The comment id.
	 *
	 * @return array The note entry, or the not-found entry.
	 */
	private function noteEntry(mixed $id): array {
		try {
			$comment = $this->commentsManager->get($id);

			return [
				'id' => $id,
				'message' => $comment->getMessage(),
				'author' => $this->authorName(comment: $comment),
				'date' => $comment->getCreationDateTime()->format('c'),
			];
		} catch (\Exception $e) {
			return $this->notFoundResult(id: $id);
		}
	}//end noteEntry()

	/**
	 * The display name of a comment's author, or the actor id when the user is unknown.
	 *
	 * @param IComment $comment The comment.
	 *
	 * @return string The author name.
	 */
	private function authorName(IComment $comment): string {
		$actor = $this->userManager->get($comment->getActorId());
		if ($actor !== null) {
			return $actor->getDisplayName();
		}

		return $comment->getActorId();
	}//end authorName()

	/**
	 * The entry of one todo id, format "{calendarId}/{uid}".
	 *
	 * @param mixed $id The todo id.
	 *
	 * @return array The todo entry, or the not-found entry.
	 */
	private function todoEntry(mixed $id): array {
		$caldata = $this->calendarData(id: $id);
		if ($caldata === null) {
			return $this->notFoundResult(id: $id);
		}

		return [
			'id' => $id,
			'title' => $this->extractIcalField(caldata: $caldata, field: 'SUMMARY') ?? '',
			'status' => $this->extractIcalField(caldata: $caldata, field: 'STATUS') ?? 'NEEDS-ACTION',
			'due' => $this->extractIcalField(caldata: $caldata, field: 'DUE'),
		];
	}//end todoEntry()

	/**
	 * The entry of one calendar event id, format "{calendarId}/{uid}".
	 *
	 * @param mixed $id The event id.
	 *
	 * @return array The event entry, or the not-found entry.
	 */
	private function eventEntry(mixed $id): array {
		$caldata = $this->calendarData(id: $id);
		if ($caldata === null) {
			return $this->notFoundResult(id: $id);
		}

		return [
			'id' => $id,
			'title' => $this->extractIcalField(caldata: $caldata, field: 'SUMMARY') ?? '',
			'start' => $this->extractIcalField(caldata: $caldata, field: 'DTSTART'),
			'end' => $this->extractIcalField(caldata: $caldata, field: 'DTEND'),
			'location' => $this->extractIcalField(caldata: $caldata, field: 'LOCATION'),
		];
	}//end eventEntry()

	/**
	 * The entry of one Talk conversation token.
	 *
	 * @param mixed $id The Talk token.
	 *
	 * @return array The Talk entry, or the not-found entry.
	 */
	private function talkEntry(mixed $id): array {
		$row = $this->lookup(id: $id, query: new LinkedEntityQuery(sql: self::TALK_SQL, params: [$id]));
		if ($row === false) {
			return $this->notFoundResult(id: $id);
		}

		return ['id' => $id, 'name' => $row['name'] ?? '', 'type' => (int)($row['type'] ?? 0)];
	}//end talkEntry()

	/**
	 * The entry of one Deck card id, format "{boardId}/{cardId}".
	 *
	 * @param mixed $id The Deck card id.
	 *
	 * @return array The Deck entry, or the not-found entry.
	 */
	private function deckEntry(mixed $id): array {
		$parts = explode('/', $id, 2);
		if (count(value: $parts) !== 2) {
			return $this->notFoundResult(id: $id);
		}

		$row = $this->lookup(id: $id, query: new LinkedEntityQuery(sql: self::DECK_SQL, params: [(int)$parts[1], (int)$parts[0]]));
		if ($row === false) {
			return $this->notFoundResult(id: $id);
		}

		return ['id' => $id, 'title' => $row['title'] ?? '', 'board' => $row['board_title'] ?? '', 'stack' => $row['stack_title'] ?? ''];
	}//end deckEntry()

	/**
	 * Create a "not found" fallback result for a missing entity.
	 *
	 * @param string $id The entity ID
	 *
	 * @return array The fallback result
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function notFoundResult(string $id): array {
		return [
			'id' => $id,
			'label' => 'Not found',
		];
	}//end notFoundResult()

	/**
	 * Extract a field value from vCard data.
	 *
	 * @param string $carddata The raw vCard string
	 * @param string $field The field name (e.g., 'FN', 'EMAIL')
	 *
	 * @return string|null The field value or null
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function extractVcardField(string $carddata, string $field): ?string {
		if (preg_match('/' . preg_quote($field, '/') . '[^:]*:(.+)/i', $carddata, $matches) === 1) {
			return trim($matches[1]);
		}

		return null;
	}//end extractVcardField()

	/**
	 * Extract a field value from iCalendar data.
	 *
	 * @param string $caldata The raw iCalendar string
	 * @param string $field The field name (e.g., 'SUMMARY', 'DTSTART')
	 *
	 * @return string|null The field value or null
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function extractIcalField(string $caldata, string $field): ?string {
		if (preg_match('/' . preg_quote($field, '/') . '[^:]*:(.+)/i', $caldata, $matches) === 1) {
			return trim($matches[1]);
		}

		return null;
	}//end extractIcalField()
}//end class
