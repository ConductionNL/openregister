<?php

/**
 * Mapper for SchemaChangelog entities.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use DateTime;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\AppFramework\Db\Entity;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use Throwable;

/**
 * Class SchemaChangelogMapper
 *
 * @template-extends QBMapper<SchemaChangelog>
 */
class SchemaChangelogMapper extends QBMapper implements SchemaChangelogMapperInterface {
	/**
	 * How long a schema's newest breaking entry is kept, in seconds.
	 *
	 * @var int
	 */
	public const NEWEST_BREAKING_TTL = 300;

	/**
	 * What the cache keeps for a schema without a breaking entry.
	 *
	 * @var string
	 */
	private const NONE = 'none';

	/**
	 * Each schema's newest breaking entry, across requests; null without a distributed cache.
	 *
	 * @var ICache|null
	 */
	private readonly ?ICache $newestBreaking;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db           Database connection.
	 * @param ICacheFactory|null $cacheFactory Builds the cross-request cache of the newest breaking entries; null for none.
	 */
	public function __construct(IDBConnection $db, ?ICacheFactory $cacheFactory = null) {
		parent::__construct(db: $db, tableName: 'openregister_schema_changelog', entityClass: SchemaChangelog::class);

		$cache = null;
		try {
			if ($cacheFactory !== null && $cacheFactory->isAvailable() === true) {
				$cache = $cacheFactory->createDistributed('openregister_schema_breaking');
			}
		} catch (Throwable $e) {
			$cache = null;
		}

		$this->newestBreaking = $cache;
	}//end __construct()

	/**
	 * Insert an entry and forget its schema's kept newest breaking entry.
	 *
	 * @param SchemaChangelog $entity The entry.
	 *
	 * @return SchemaChangelog The inserted entry.
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		$inserted = parent::insert(entity: $entity);
		$this->forgetNewestBreaking(entity: $inserted);

		return $inserted;
	}//end insert()

	/**
	 * Update an entry and forget its schema's kept newest breaking entry.
	 *
	 * @param SchemaChangelog $entity The entry.
	 *
	 * @return SchemaChangelog The updated entry.
	 */
	#[\Override]
	public function update(Entity $entity): Entity {
		$updated = parent::update(entity: $entity);
		$this->forgetNewestBreaking(entity: $updated);

		return $updated;
	}//end update()

	/**
	 * Delete an entry and forget its schema's kept newest breaking entry.
	 *
	 * @param SchemaChangelog $entity The entry.
	 *
	 * @return SchemaChangelog The deleted entry.
	 */
	#[\Override]
	public function delete(Entity $entity): Entity {
		$deleted = parent::delete(entity: $entity);
		$this->forgetNewestBreaking(entity: $deleted);

		return $deleted;
	}//end delete()

	/**
	 * Find a changelog entry by id.
	 *
	 * @param int $id The entry id.
	 *
	 * @return SchemaChangelog The entry.
	 *
	 * @throws DoesNotExistException When not found.
	 */
	#[\Override]
	public function find(int $id): SchemaChangelog {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find changelog entries for a schema, newest first.
	 *
	 * @param int $schemaId The schema id.
	 * @param ListQuery $query The page: its size and offset, unbounded for every row.
	 *
	 * @return SchemaChangelog[] The entries.
	 */
	#[\Override]
	public function findBySchema(int $schemaId, ListQuery $query): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('schema_id', $qb->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC');

		(new QueryPage(limit: $query->limitOrNull(), offset: $query->offset))->applyTo(qb: $qb);

		return $this->findEntities(query: $qb);
	}//end findBySchema()

	/**
	 * Create a changelog entry from an array of values.
	 *
	 * @param array<string, mixed> $data The entry values.
	 *
	 * @return SchemaChangelog The persisted entry.
	 */
	#[\Override]
	public function createFromArray(array $data): SchemaChangelog {
		$entry = new SchemaChangelog();
		$entry->hydrate($data);

		if ($entry->getCreated() === null) {
			$entry->setCreated(new DateTime());
		}

		return $this->insert(entity: $entry);
	}//end createFromArray()

	/**
	 * The newest breaking entry of a schema created since a moment, or null.
	 *
	 * @param int      $schemaId The schema.
	 * @param DateTime $since    The earliest creation.
	 *
	 * @return SchemaChangelog|null The entry.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	#[\Override]
	public function findLatestBreakingSince(int $schemaId, DateTime $since): ?SchemaChangelog {
		$newest = $this->newestBreaking(schemaId: $schemaId);
		if ($newest === false) {
			return $this->readLatestBreakingSince(schemaId: $schemaId, since: $since);
		}

		if ($newest === null || self::createdSince(entry: $newest, since: $since) === false) {
			return null;
		}

		return $newest;
	}//end findLatestBreakingSince()

	/**
	 * Whether an entry was created at or after a moment.
	 *
	 * @param SchemaChangelog $entry The entry.
	 * @param DateTime        $since The moment.
	 *
	 * @return bool True when its creation is known and not before $since.
	 */
	private static function createdSince(SchemaChangelog $entry, DateTime $since): bool {
		$created = $entry->getCreated();
		return $created !== null && $created >= $since;
	}//end createdSince()

	/**
	 * A schema's newest breaking entry, kept across requests.
	 *
	 * The answer for any `since` follows from the newest entry alone: it is the
	 * answer when it was created since then, and otherwise there is none. An
	 * insert, update or delete of an entry forgets it; the TTL bounds a change
	 * made outside this mapper.
	 *
	 * @param int $schemaId The schema.
	 *
	 * @return SchemaChangelog|null|false The entry, null when there is none, false without a cache.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	private function newestBreaking(int $schemaId): SchemaChangelog|null|false {
		if ($this->newestBreaking === null) {
			return false;
		}

		try {
			$hit = self::decodeKept(kept: $this->newestBreaking->get((string)$schemaId));
			if ($hit !== false) {
				return $hit;
			}

			return $this->readAndKeepNewestBreaking(schemaId: $schemaId, cache: $this->newestBreaking);
		} catch (Throwable $e) {
			return false;
		}
	}//end newestBreaking()

	/**
	 * Read a schema's newest breaking entry from the database and keep it, or a kept 'none'.
	 *
	 * @param int    $schemaId The schema.
	 * @param ICache $cache    The cache that keeps it.
	 *
	 * @return SchemaChangelog|null The entry, null when there is none.
	 */
	private function readAndKeepNewestBreaking(int $schemaId, ICache $cache): ?SchemaChangelog {
		$entry = $this->readLatestBreakingSince(schemaId: $schemaId, since: null);
		$kept  = self::NONE;
		if ($entry !== null) {
			$kept = serialize($entry);
		}

		$cache->set((string)$schemaId, $kept, self::NEWEST_BREAKING_TTL);

		return $entry;
	}//end readAndKeepNewestBreaking()

	/**
	 * Decode a kept newest breaking entry.
	 *
	 * @param mixed $kept The cached value.
	 *
	 * @return SchemaChangelog|null|false The entry, null for a kept 'none', false for a miss.
	 */
	private static function decodeKept($kept): SchemaChangelog|null|false {
		if ($kept === self::NONE) {
			return null;
		}

		if (is_string($kept) === false) {
			return false;
		}

		$entry = unserialize($kept, ['allowed_classes' => [SchemaChangelog::class, DateTime::class, \DateTimeImmutable::class]]);
		if ($entry instanceof SchemaChangelog) {
			return $entry;
		}

		return false;
	}//end decodeKept()

	/**
	 * Forget the kept newest breaking entry of an entry's schema.
	 *
	 * @param Entity $entity The entry written.
	 *
	 * @return void
	 */
	private function forgetNewestBreaking(Entity $entity): void {
		if ($this->newestBreaking === null || $entity instanceof SchemaChangelog === false) {
			return;
		}

		try {
			$this->newestBreaking->remove((string)$entity->getSchemaId());
		} catch (Throwable $e) {
			// The TTL bounds an entry that could not be forgotten.
			return;
		}
	}//end forgetNewestBreaking()

	/**
	 * Read the newest breaking entry of a schema, created since a moment when one is given.
	 *
	 * @param int           $schemaId The schema.
	 * @param DateTime|null $since    The earliest creation, or null for any.
	 *
	 * @return SchemaChangelog|null The entry.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
	 */
	private function readLatestBreakingSince(int $schemaId, ?DateTime $since): ?SchemaChangelog {
		$qb = $this->newestBreakingQuery(schemaId: $schemaId);
		if ($since !== null) {
			$qb->andWhere($qb->expr()->gte('created', $qb->createNamedParameter($since, IQueryBuilder::PARAM_DATETIME_MUTABLE)));
		}

		$entries = $this->findEntities(query: $qb);
		if ($entries === []) {
			return null;
		}

		return $entries[0];
	}//end readLatestBreakingSince()

	/**
	 * The query for a schema's newest breaking entry.
	 *
	 * @param int $schemaId The schema.
	 *
	 * @return IQueryBuilder
	 */
	private function newestBreakingQuery(int $schemaId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('schema_id', $qb->createNamedParameter($schemaId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('classification', $qb->createNamedParameter('breaking')))
			->orderBy('id', 'DESC')
			->setMaxResults(1);

		return $qb;
	}//end newestBreakingQuery()

	/**
	 * Record on an entry how many the breaking-change notice told, and when.
	 *
	 * @param SchemaChangelog $entry The entry.
	 * @param int             $count How many were told.
	 *
	 * @return SchemaChangelog The updated entry.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	#[\Override]
	public function recordNotice(SchemaChangelog $entry, int $count): SchemaChangelog {
		$entry->setNoticeSentTo($count);
		$entry->setNoticeSentAt(new DateTime());

		return $this->update(entity: $entry);
	}//end recordNotice()
}//end class
