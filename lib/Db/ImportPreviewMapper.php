<?php

/**
 * Mapper for ImportPreview entities.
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
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Symfony\Component\Uid\Uuid;

/**
 * Class ImportPreviewMapper
 *
 * @template-extends QBMapper<ImportPreview>
 */
class ImportPreviewMapper extends QBMapper implements ImportPreviewFinderInterface, ImportPreviewMapperInterface {
	/**
	 * The states of a preview still in use, whose rows are never pruned.
	 */
	private const IN_FLIGHT = [ImportPreview::STATE_PREVIEWING, ImportPreview::STATE_COMMITTING];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_import_previews', entityClass: ImportPreview::class);

	}//end __construct()

	/**
	 * Find a preview by its numeric id.
	 *
	 * @param int $id The preview id.
	 *
	 * @return ImportPreview The preview.
	 *
	 * @throws DoesNotExistException When no such preview exists.
	 */
	#[\Override]
	public function find(int $id): ImportPreview {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find a preview by its uuid.
	 *
	 * @param string $uuid The preview uuid.
	 *
	 * @return ImportPreview The preview.
	 *
	 * @throws DoesNotExistException When no such preview exists.
	 */
	#[\Override]
	public function findByUuid(string $uuid): ImportPreview {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		return $this->findEntity(query: $qb);
	}//end findByUuid()

	/**
	 * List the previews of one actor, newest first.
	 *
	 * @param string    $createdBy The actor's uid.
	 * @param ListQuery $query     The page (unbounded for every preview) and the optional `state` filter.
	 *
	 * @return ImportPreview[] The actor's previews.
	 */
	#[\Override]
	public function findByActor(string $createdBy, ListQuery $query=new ListQuery(limit: ListQuery::UNBOUNDED)): array {
		$state = ($query->filters['state'] ?? null);
		$qb    = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('created_by', $qb->createNamedParameter($createdBy)))
			->orderBy('id', 'DESC');

		if ($state !== null) {
			$qb->andWhere($qb->expr()->eq('state', $qb->createNamedParameter($state)));
		}

		(new QueryPage(limit: $query->limitOrNull(), offset: $query->offset))->applyTo(qb: $qb);

		return $this->findEntities(query: $qb);
	}//end findByActor()

	/**
	 * Create a preview from an array, stamping the uuid and timestamps.
	 *
	 * @param array<string, mixed> $data The preview fields.
	 *
	 * @return ImportPreview The persisted preview.
	 */
	#[\Override]
	public function createFromArray(array $data): ImportPreview {
		$preview = $this->previewFrom(data: $data);

		if ($preview->getUuid() === null) {
			$preview->setUuid(Uuid::v4()->toRfc4122());
		}

		$now = new DateTime();
		$preview->setCreated($now);
		$preview->setUpdated($now);

		return $this->insert(entity: $preview);
	}//end createFromArray()

	/**
	 * A new preview with every known field of the data set through its setter.
	 *
	 * @param array<string, mixed> $data The fields.
	 *
	 * @return ImportPreview The preview, not yet stored.
	 */
	private function previewFrom(array $data): ImportPreview {
		$preview = new ImportPreview();

		foreach ($data as $key => $value) {
			// Not method_exists(): an Entity's setters are magic, so
			// method_exists() answers false for every one of them and the
			// whole record would be written empty without a single error.
			$method = 'set'.ucfirst($key);

			try {
				$preview->$method($value);
			} catch (\Exception $exception) {
				// An unknown field is ignored, as Entity::__call already does.
			}
		}

		return $preview;
	}//end previewFrom()

	/**
	 * Runs created before a moment whose row detail has not been pruned yet,
	 * oldest first. A run still being decided or written is never offered.
	 *
	 * @param DateTime $before The moment.
	 * @param int      $limit  At most this many.
	 *
	 * @return ImportPreview[] The runs.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-import-detail-is-pruned-while-the-run-survives-req-rcn-007
	 */
	#[\Override]
	public function findUnprunedBefore(DateTime $before, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->lt('created', $qb->createNamedParameter($before, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->isNull('rows_pruned_at'))
			->andWhere($qb->expr()->notIn('state', $qb->createNamedParameter(self::IN_FLIGHT, IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('created', 'ASC')
			->setMaxResults(max(1, $limit));

		return $this->findEntities(query: $qb);
	}//end findUnprunedBefore()

	/**
	 * Persist a preview, moving its updated timestamp.
	 *
	 * @param ImportPreview $preview The preview to persist.
	 *
	 * @return ImportPreview The persisted preview.
	 */
	#[\Override]
	public function persist(ImportPreview $preview): ImportPreview {
		$preview->setUpdated(new DateTime());

		return $this->update(entity: $preview);
	}//end persist()
}//end class
