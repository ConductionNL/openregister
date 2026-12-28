<?php

/**
 * DetectedEntityStore: finds or creates the catalogue entity a detection belongs to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\GdprEntity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use Symfony\Component\Uid\Uuid;

/**
 * Looks a detected entity up by type, value and organisation, and stores it when it is new.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
class DetectedEntityStore {

	/**
	 * Constructor.
	 *
	 * @param EntityRecognitionStores $stores The entity store and the DB connection.
	 */
	public function __construct(
		private readonly EntityRecognitionStores $stores,
	) {
	}//end __construct()

	/**
	 * Find or create an entity.
	 *
	 * @param array       $detected     One detected entity: its type, value and (optional) category.
	 * @param string|null $organisation The organisation of the chunk it was found in; looked up and stamped within it.
	 *
	 * @return GdprEntity Entity instance.
	 *
	 * @throws Exception When entity creation fails.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function findOrCreate(array $detected, ?string $organisation=null): GdprEntity {
		$type = $detected['type'];
		// Scrub the value to valid UTF-8: text extracted from some PDFs
		// contains ill-formed byte sequences (e.g. a stray 0xC3 lead byte)
		// that PostgreSQL (UTF8) rejects with SQLSTATE[22021], aborting the
		// insert and losing the entity.
		$value     = $this->scrubUtf8(value: trim((string)($detected['value'] ?? '')));
		$category  = ($detected['category'] ?? EntityCategory::forType(type: $type));
		$candidate = self::candidate(identity: ['type' => $type, 'value' => $value], organisation: $organisation);

		$existing = $this->existing(candidate: $candidate);
		if ($existing !== null) {
			// Update timestamp.
			$existing->setUpdatedAt(new DateTime());
			$this->stores->entityMapper->update($existing);
			return $existing;
		}

		return $this->insertNew(candidate: $candidate, category: $category);
	}//end findOrCreate()

	/**
	 * Replace the ill-formed UTF-8 byte sequences of a string.
	 *
	 * PostgreSQL's UTF8 encoding rejects them on insert (SQLSTATE[22021]), which
	 * would abort the entity-relation insert and silently drop the entity.
	 *
	 * @param string $value The (possibly ill-formed) input string.
	 *
	 * @return string A valid-UTF-8 string.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) iconv warns on the very ill-formed bytes it drops; @ silences that warning.
	 */
	public function scrubUtf8(string $value): string {
		if ($value === '') {
			return $value;
		}

		if (function_exists('mb_scrub') === true) {
			// The mb_scrub() call returns string, so no is_string() re-check.
			return mb_scrub($value, 'UTF-8');
		}

		$converted = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

		if ($converted === false) {
			return $value;
		}

		return $converted;
	}//end scrubUtf8()

	/**
	 * An unsaved entity with a type, value and organisation, to look up or store.
	 *
	 * @param array{type: string, value: string} $identity     The entity type and its scrubbed value.
	 * @param string|null                        $organisation The organisation, null for none.
	 *
	 * @return GdprEntity The candidate.
	 */
	private static function candidate(array $identity, ?string $organisation): GdprEntity {
		$candidate = new GdprEntity();
		$candidate->setOrganisation($organisation);
		$candidate->setType($identity['type']);
		$candidate->setValue($identity['value']);

		return $candidate;
	}//end candidate()

	/**
	 * Store a candidate no stored entity matched as a new entity of its category.
	 *
	 * @param GdprEntity $candidate The entity: its type, value and organisation.
	 * @param string     $category  Its category.
	 *
	 * @return GdprEntity The stored entity.
	 *
	 * @throws Exception When entity creation fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 */
	private function insertNew(GdprEntity $candidate, string $category): GdprEntity {
		$candidate->setUuid((string)Uuid::v4());
		$candidate->setCategory($category);
		$candidate->setDetectedAt(new DateTime());
		$candidate->setUpdatedAt(new DateTime());

		return $this->stores->entityMapper->insert($candidate);
	}//end insertNew()

	/**
	 * The stored entity with a candidate's type and value, in the candidate's organisation.
	 *
	 * One organisation's entity row is never reused by another; an entity
	 * without organisation is only found by a candidate without one.
	 *
	 * @param GdprEntity $candidate The entity to look for: its type, value and organisation.
	 *
	 * @return GdprEntity|null The first match, or null when there is none.
	 */
	private function existing(GdprEntity $candidate): ?GdprEntity {
		$qb = $this->existingQuery(candidate: $candidate);

		try {
			/*
			 * @psalm-suppress InaccessibleMethod - findEntities is accessible via inheritance.
			 */

			$existingEntities = $this->stores->entityMapper->findEntitiesPublic($qb);
		} catch (DoesNotExistException $e) {
			return null;
		}

		return ($existingEntities[0] ?? null);
	}//end existing()

	/**
	 * The query for the first stored entity with a candidate's type, value and organisation.
	 *
	 * @param GdprEntity $candidate The entity to look for.
	 *
	 * @return IQueryBuilder The query.
	 */
	private function existingQuery(GdprEntity $candidate): IQueryBuilder {
		$qb = $this->stores->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_entities')
			->where($qb->expr()->eq('type', $qb->createNamedParameter($candidate->getType())))
			->andWhere($qb->expr()->eq('value', $qb->createNamedParameter($candidate->getValue())))
			->setMaxResults(1);
		// One organisation's entity row is never reused by another.
		$organisationMatch = $qb->expr()->isNull('organisation');
		if ($candidate->getOrganisation() !== null) {
			$organisationMatch = $qb->expr()->eq('organisation', $qb->createNamedParameter($candidate->getOrganisation()));
		}

		return $qb->andWhere($organisationMatch);
	}//end existingQuery()
}//end class
