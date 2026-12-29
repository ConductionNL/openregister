<?php

/**
 * CommentNoteObjectSourceProvider — serves the `nc-note` virtual schema's objects
 * live from the notes the acting user wrote on OpenRegister objects (read-only).
 *
 * A note on an object is a Nextcloud comment with objectType "openregister" and
 * the object's uuid as objectId (see NoteService). Notes are read per object;
 * nothing lists one person's notes across objects. This provider projects the
 * acting user's OWN notes, newest first, as virtual ObjectEntities (uuid =
 * comment id; object = {id, message, objectId, objectTitle, registerId,
 * schemaId, created}), so a dashboard can show "my notes" back. It never writes.
 *
 * Scoped to the acting user by construction: only comments whose actor is that
 * user are read, so another person's note is absent, never denied. The object's
 * title is read for context on an object the user already wrote on; an object
 * that cannot be found leaves the title empty.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\App\IAppManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Read-only object-source provider over the acting user's own notes on objects.
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
 */
class CommentNoteObjectSourceProvider implements ObjectSourceProvider {

	use InstalledAppCheck;

	/**
	 * NC app id whose install-state gates this provider.
	 *
	 * @var string
	 */
	private const REQUIRED_APP = 'comments';

	/**
	 * The comment objectType OpenRegister notes carry (NoteService::OBJECT_TYPE).
	 *
	 * @var string
	 */
	private const OBJECT_TYPE = 'openregister';

	/**
	 * The most notes one read returns; the newest are kept.
	 *
	 * @var int
	 */
	private const READ_CAP = 200;

	/**
	 * Uuids per cross-table lookup (the statement repeats each per magic table).
	 *
	 * @var int
	 */
	private const LOOKUP_CHUNK = 25;

	/**
	 * The acting user's comments, read once per request, by uid.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $commentsByUser = [];

	/**
	 * Constructor.
	 *
	 * @param IAppManager                    $appManager  App availability checks.
	 * @param IDBConnection                  $db          The database the comments live in.
	 * @param IUserSession                   $userSession The acting-user session.
	 * @param MagicCrossTableReaderInterface $objects     Finds the noted objects by uuid, for their titles.
	 * @param LoggerInterface                $logger      Logger for read failures.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IDBConnection $db,
		private readonly IUserSession $userSession,
		private readonly MagicCrossTableReaderInterface $objects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The provider id.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'notes-source';
	}//end getId()

	/**
	 * {@inheritDoc}
	 *
	 * Pages the comments first and reads the noted objects' titles for that page only: the title lookup scans
	 * every magic table, so reading it for all notes made a one-note read cost seconds on a large install.
	 *
	 * @param SourcedTable         $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $query  Query (limit/offset).
	 *
	 * @return ObjectEntity[] The virtual objects, newest first.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
	 */
	#[\Override]
	public function findAll(SourcedTable $source, array $query = []): array {
		$limit  = (int)($query['limit'] ?? self::READ_CAP);
		$offset = (int)($query['offset'] ?? 0);

		return $this->noteEntities(source: $source, comments: array_slice($this->comments(), $offset, $limit));
	}//end findAll()

	/**
	 * {@inheritDoc}
	 *
	 * Every note of the acting user up to the read cap, counted from the comments alone (no title lookup).
	 *
	 * @param SourcedTable         $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $query  Query; limit and offset do not narrow a count.
	 *
	 * @return int The number of notes.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
	 */
	#[\Override]
	public function count(SourcedTable $source, array $query = []): int {
		return count($this->comments());
	}//end count()

	/**
	 * {@inheritDoc}
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param string       $id     The note's comment id.
	 *
	 * @return ObjectEntity|null The note, or null when it is not one of the acting user's.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
	 */
	#[\Override]
	public function find(SourcedTable $source, string $id): ?ObjectEntity {
		foreach ($this->comments() as $comment) {
			if ((string)($comment['id'] ?? '') === $id) {
				return $this->noteEntities(source: $source, comments: [$comment])[0];
			}
		}

		return null;
	}//end find()

	/**
	 * The given notes as virtual objects, each with its noted object's title.
	 *
	 * @param SourcedTable                     $source   The register and schema the notes belong to.
	 * @param array<int, array<string, mixed>> $comments The comment rows.
	 *
	 * @return ObjectEntity[] The virtual objects, in the order given.
	 */
	private function noteEntities(SourcedTable $source, array $comments): array {
		$objects = $this->objectsByUuid(uuids: array_column($comments, 'object_id'));

		$projection = new CommentNoteRow();
		$entities   = [];
		foreach ($comments as $comment) {
			$row = $projection->project(comment: $comment, object: ($objects[(string)$comment['object_id']] ?? null));
			$entities[] = $source->binding()->toEntity(uuid: $row['id'], data: $row);
		}

		return $entities;
	}//end noteEntities()

	/**
	 * The acting user's own notes on objects, newest first, read once per request; empty when nobody is signed
	 * in or the read fails.
	 *
	 * @return array<int, array<string, mixed>> The comment rows.
	 */
	private function comments(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}

		$userId = $user->getUID();
		if (isset($this->commentsByUser[$userId]) === false) {
			$rows = $this->readOwnComments(userId: $userId);
			if ($rows === null) {
				return [];
			}

			$this->commentsByUser[$userId] = $rows;
		}

		return $this->commentsByUser[$userId];
	}//end comments()

	/**
	 * The user's own comments, or null when the read fails (logged).
	 *
	 * @param string $userId The acting user's uid.
	 *
	 * @return array<int, array<string, mixed>>|null The comment rows, or null on failure.
	 */
	private function readOwnComments(string $userId): ?array {
		try {
			return $this->ownComments(userId: $userId);
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:notes-source] could not read notes: ' . $e->getMessage());
			return null;
		}

	}//end readOwnComments()

	/**
	 * The user's comments on OpenRegister objects, newest first.
	 *
	 * @param string $userId The acting user's uid.
	 *
	 * @return array<int, array<string, mixed>> The comment rows.
	 */
	private function ownComments(string $userId): array {
		$result = $this->ownCommentsQuery(userId: $userId)->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end ownComments()

	/**
	 * The query for the user's comments on OpenRegister objects, newest first, capped.
	 *
	 * @param string $userId The acting user's uid.
	 *
	 * @return IQueryBuilder The query, not yet run.
	 */
	private function ownCommentsQuery(string $userId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'message', 'object_id', 'creation_timestamp')
			->from('comments')
			->where($qb->expr()->eq('object_type', $qb->createNamedParameter(self::OBJECT_TYPE)))
			->andWhere($qb->expr()->eq('actor_type', $qb->createNamedParameter('users')))
			->andWhere($qb->expr()->eq('actor_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('verb', $qb->createNamedParameter('comment')))
			->orderBy('creation_timestamp', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults(self::READ_CAP);

		return $qb;

	}//end ownCommentsQuery()

	/**
	 * The noted objects by uuid; a chunk that cannot be read is left out.
	 *
	 * @param array<int, mixed> $uuids The noted objects' uuids.
	 *
	 * @return array<string, object> The objects found, by uuid.
	 */
	private function objectsByUuid(array $uuids): array {
		$uuids = array_values(array_unique(array_filter(array_map('strval', $uuids), fn (string $uuid): bool => $uuid !== '')));

		$found = [];
		foreach (array_chunk($uuids, self::LOOKUP_CHUNK) as $chunk) {
			try {
				foreach ($this->objects->findMultipleAcrossAllMagicTables(uuids: $chunk) as $object) {
					$found[(string)$object->getUuid()] = $object;
				}
			} catch (Throwable $e) {
				$this->logger->debug('[ObjectSource:notes-source] could not read noted objects: ' . $e->getMessage());
			}
		}

		return $found;
	}//end objectsByUuid()
}//end class
