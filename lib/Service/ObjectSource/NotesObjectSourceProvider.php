<?php

/**
 * NotesObjectSourceProvider — serves the `nc-note` virtual schema: the acting
 * user's own notes on OpenRegister objects (read-only).
 *
 * A note on an object is a Nextcloud comment with objectType `openregister`
 * and the object's uuid as objectId (see NoteService). Nothing else lists a
 * person's notes across objects, so a start page cannot show "my notes". This
 * provider reads the acting user's comments of that type, newest first, and
 * projects each as a virtual object carrying the note's message, when it was
 * written, and the object it is on (title, register, schema, link).
 *
 * Scoping: only comments whose actor is the acting user, and only on objects
 * that user can still read (the object is looked up with RBAC and
 * multitenancy on). A note on an object the reader lost access to is absent,
 * exactly like one that does not exist, so the projection is no oracle for
 * objects or their titles. Never writes.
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
 * @spec openspec/changes/my-notes-virtual-schema/specs/my-notes-virtual-schema/spec.md#requirement-a-reader-lists-their-own-notes-on-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\DeepLinkRegistryServiceInterface;
use OCP\App\IAppManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Read-only object-source provider over the acting user's notes on objects.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A projection joins comments, objects and links by nature.
 */
class NotesObjectSourceProvider implements ObjectSourceProvider {

	use CountsThroughFindAll;
	use InstalledAppCheck;

	/**
	 * NC app id whose install-state gates this provider (comments are core's).
	 *
	 * @var string
	 */
	private const REQUIRED_APP = 'comments';

	/**
	 * The comments objectType NoteService stores object notes under.
	 *
	 * @var string
	 */
	private const OBJECT_TYPE = 'openregister';

	/**
	 * At most this many of a person's newest notes are read per request.
	 *
	 * @var int
	 */
	private const MAX_NOTES = 500;

	/**
	 * A note's name is its message, cut to this many characters.
	 *
	 * @var int
	 */
	private const NAME_LENGTH = 80;

	/**
	 * App availability checks.
	 *
	 * @var IAppManager
	 */
	private readonly IAppManager $appManager;

	/**
	 * Logger for read failures.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection                    $db          Database connection (the comments table).
	 * @param IUserSession                     $userSession The acting user.
	 * @param MagicObjectFinderInterface       $objects     Finds an object by uuid in any register, under RBAC.
	 * @param DeepLinkRegistryServiceInterface $deepLinks   The owning app's page for an object, when it registered one.
	 * @param IURLGenerator                    $urls        Builds OpenRegister's own object page as the fallback link.
	 * @param OptionalAppBridge                $app         Whether the comments app is installed, and the log.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IUserSession $userSession,
		private readonly MagicObjectFinderInterface $objects,
		private readonly DeepLinkRegistryServiceInterface $deepLinks,
		private readonly IURLGenerator $urls,
		OptionalAppBridge $app,
	) {
		$this->appManager = $app->appManager;
		$this->logger = $app->logger;
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The provider id.
	 */
	public function getId(): string {
		return 'notes-source';
	}//end getId()

	/**
	 * {@inheritDoc}
	 *
	 * Null when the note is absent, not the acting user's, or on an object they
	 * cannot read: the three are indistinguishable.
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param string       $id     The note (comment) id.
	 *
	 * @return ObjectEntity|null The virtual object, or null when absent/denied.
	 */
	public function find(SourcedTable $source, string $id): ?ObjectEntity {
		if (ctype_digit($id) === false) {
			return null;
		}

		foreach ($this->readRows(commentId: (int) $id) as $row) {
			$note = $this->project(row: $row);
			if ($note !== null) {
				return $this->toEntity(source: $source, note: $note);
			}
		}

		return null;
	}//end find()

	/**
	 * {@inheritDoc}
	 *
	 * Newest first. Honours `_search` / `filters.search` (message or object
	 * title, case-insensitive), `limit` and `offset`.
	 *
	 * @param SourcedTable         $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $query  Query (filters/search/limit/offset).
	 *
	 * @return ObjectEntity[] The matching virtual objects.
	 */
	public function findAll(SourcedTable $source, array $query = []): array {
		$search = mb_strtolower(trim((string) ($query['filters']['search'] ?? $query['_search'] ?? $query['search'] ?? '')));
		$limit = (int) ($query['limit'] ?? 200);
		$offset = max(0, (int) ($query['offset'] ?? 0));

		$notes = [];
		foreach ($this->readRows(commentId: null) as $row) {
			$note = $this->project(row: $row);
			if ($note === null || $this->matches(note: $note, search: $search) === false) {
				continue;
			}

			$notes[] = $note;
		}

		$length = null;
		if ($limit > 0) {
			$length = $limit;
		}

		$page = array_slice($notes, $offset, $length);

		return array_map(
			fn (array $note): ObjectEntity => $this->toEntity(source: $source, note: $note),
			$page
		);
	}//end findAll()

	/**
	 * A note as a virtual object, named after its first words so a list of
	 * them reads as text rather than ids.
	 *
	 * @param SourcedTable         $source The register and schema the notes belong to.
	 * @param array<string, mixed> $note   The note's data.
	 *
	 * @return ObjectEntity The virtual object (never saved).
	 */
	private function toEntity(SourcedTable $source, array $note): ObjectEntity {
		$entity = $source->binding()->toEntity(uuid: $note['id'], data: $note);
		$name = trim(preg_replace('/\s+/u', ' ', (string) $note['message']) ?? '');
		if (mb_strlen($name) > self::NAME_LENGTH) {
			$name = rtrim(mb_substr($name, 0, self::NAME_LENGTH - 1)) . '…';
		}

		$entity->setName($name);
		return $entity;
	}//end toEntity()

	/**
	 * The acting user's comment rows on OpenRegister objects, newest first.
	 *
	 * @param int|null $commentId Only this comment, or null for all.
	 *
	 * @return array<int, array<string, mixed>> Raw rows (id, message, object_id, creation_timestamp).
	 */
	private function readRows(?int $commentId): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}

		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'message', 'object_id', 'creation_timestamp')
				->from('comments')
				->where($qb->expr()->eq('object_type', $qb->createNamedParameter(self::OBJECT_TYPE)))
				->andWhere($qb->expr()->eq('actor_type', $qb->createNamedParameter('users')))
				->andWhere($qb->expr()->eq('actor_id', $qb->createNamedParameter($user->getUID())))
				->andWhere($qb->expr()->eq('verb', $qb->createNamedParameter('comment')))
				->orderBy('creation_timestamp', 'DESC')
				->addOrderBy('id', 'DESC')
				->setMaxResults(self::MAX_NOTES);
			if ($commentId !== null) {
				$qb->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($commentId, IQueryBuilder::PARAM_INT)));
			}

			$result = $qb->executeQuery();
			$rows = $result->fetchAll();
			$result->closeCursor();
			return $rows;
		} catch (Throwable $e) {
			$this->logger->warning('[ObjectSource:notes-source] could not list notes: ' . $e->getMessage());
			return [];
		}
	}//end readRows()

	/**
	 * Project one comment row onto a note, or null when its object is not
	 * readable by the acting user.
	 *
	 * @param array<string, mixed> $row The comment row.
	 *
	 * @return array<string, mixed>|null The note's data.
	 */
	private function project(array $row): ?array {
		$objectUuid = (string) ($row['object_id'] ?? '');
		if ($objectUuid === '') {
			return null;
		}

		try {
			$found = $this->objects->findAcrossAllSources(identifier: $objectUuid);
		} catch (Throwable $e) {
			return null;
		}

		$object = $found['object'];
		$register = $found['register'] ?? null;
		$schema = $found['schema'] ?? null;

		return [
			'id'          => (string) $row['id'],
			'message'     => (string) ($row['message'] ?? ''),
			'objectUuid'  => $objectUuid,
			'objectTitle' => (string) ($object->getName() ?? $objectUuid),
			'register'    => $register?->getSlug(),
			'schema'      => $schema?->getSlug(),
			'objectUrl'   => $this->linkTo(object: $object, register: $register, schema: $schema),
			'created'     => $this->isoDate(value: $row['creation_timestamp'] ?? null),
		];
	}//end project()

	/**
	 * The page an object opens on: its app's deep link, else OpenRegister's own.
	 *
	 * @param ObjectEntity $object   The object.
	 * @param mixed        $register Its register, or null.
	 * @param mixed        $schema   Its schema, or null.
	 *
	 * @return string|null The absolute URL, or null when neither is known.
	 */
	private function linkTo(ObjectEntity $object, mixed $register, mixed $schema): ?string {
		if ($register === null || $schema === null) {
			return null;
		}

		try {
			$deepLink = $this->deepLinks->resolveUrl((int) $register->getId(), (int) $schema->getId(), (array) $object->getObject());
			if ($deepLink !== null && $deepLink !== '') {
				return $deepLink;
			}

			return $this->urls->linkToRouteAbsolute(
				'openregister.ui.objectDetail',
				['register' => (string) $register->getSlug(), 'schema' => (string) $schema->getSlug(), 'id' => (string) $object->getUuid()]
			);
		} catch (Throwable $e) {
			return null;
		}
	}//end linkTo()

	/**
	 * Whether a note matches a lower-cased search term.
	 *
	 * @param array<string, mixed> $note   The note.
	 * @param string               $search The term, '' for any.
	 *
	 * @return bool True when it matches.
	 */
	private function matches(array $note, string $search): bool {
		if ($search === '') {
			return true;
		}

		return str_contains(mb_strtolower((string) $note['message']), $search)
			|| str_contains(mb_strtolower((string) $note['objectTitle']), $search);
	}//end matches()

	/**
	 * A database timestamp as ISO-8601, or null.
	 *
	 * @param mixed $value The stored value (string or DateTime).
	 *
	 * @return string|null The ISO-8601 date.
	 */
	private function isoDate(mixed $value): ?string {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format(DateTimeInterface::ATOM);
		} catch (Throwable $e) {
			return null;
		}
	}//end isoDate()
}//end class
