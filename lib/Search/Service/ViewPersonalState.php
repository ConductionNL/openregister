<?php

/**
 * ViewPersonalState: the saved views a user owns, as a section of their user migration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\PersonalStateSectionInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Exports a user's own views as portable rows and restores them, private, on the target.
 *
 * The views are read straight from the table by owner: the mapper's list reads
 * answer what a signed-in caller may see, and a user migration runs from the
 * command line for what the user HOLDS. A row carries the name, description,
 * default flag, query and presentation; never the sharing, the favourites or
 * the public flag, which belong to the source instance's people.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
class ViewPersonalState implements PersonalStateSectionInterface {

	/**
	 * The saved views table.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_views';

	/**
	 * The query keys whose entries are register references, then schema references.
	 *
	 * @var array<string, string>
	 */
	private const REFERENCE_KEYS = ['registers' => 'register', 'schemas' => 'schema'];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection           $db        Reads the views a user owns.
	 * @param ViewMapperInterface     $views     Stores a restored view.
	 * @param RegisterMapperInterface $registers Translates register references.
	 * @param SchemaMapperInterface   $schemas   Translates schema references.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ViewMapperInterface $views,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The views this user owns, oldest first, as the archive holds them.
	 *
	 * @param string $userId The user.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function export(string $userId): array {
		if ($userId === '') {
			return [];
		}

		$result = $this->ownedBy(userId: $userId)->executeQuery();
		$rows   = [];
		while (($row = $result->fetch()) !== false) {
			$rows[] = $this->portable(view: (new View())->withRow(row: $row));
		}

		$result->closeCursor();

		return $rows;
	}//end export()

	/**
	 * The read of the views one user owns, oldest first.
	 *
	 * @param string $userId The owner.
	 *
	 * @return IQueryBuilder
	 */
	private function ownedBy(string $userId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('owner', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->orderBy('id', 'ASC');

		return $qb;
	}//end ownedBy()

	/**
	 * Restore one view for the user, private; false when a reference is not on this instance or the insert fails.
	 *
	 * @param string               $userId The owner on this instance.
	 * @param array<string, mixed> $row    The view as export() wrote it.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-objects-are-not-exported-and-both-ends-say-so-req-pum-002
	 */
	#[\Override]
	public function restore(string $userId, array $row): bool {
		$view = $this->localView(userId: $userId, row: $row);
		if ($view === null) {
			return false;
		}

		try {
			$this->views->insert($view);
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end restore()

	/**
	 * The private view a row restores to for the user, or null when one of its references is not on this instance.
	 *
	 * @param string               $userId The owner on this instance.
	 * @param array<string, mixed> $row    The view as export() wrote it.
	 *
	 * @return View|null
	 */
	private function localView(string $userId, array $row): ?View {
		$query = $this->localQuery(query: (self::arrayOrNull(value: ($row['query'] ?? null)) ?? []));
		if ($query === null) {
			return null;
		}

		$view = new View();
		$view->setName((string)($row['name'] ?? ''));
		$view->setDescription(self::stringOrNull(value: ($row['description'] ?? null)));
		$view->setOwner($userId);
		$view->setIsPublic(false);
		$view->setIsDefault(($row['isDefault'] ?? false) === true);
		$view->setQuery($query);
		$view->setPresentation(self::arrayOrNull(value: ($row['presentation'] ?? null)));

		return $view;
	}//end localView()

	/**
	 * An archived query with its register and schema slugs turned into local ids, or null when one is not here.
	 *
	 * @param array<mixed> $query The query as export() wrote it.
	 *
	 * @return array<mixed>|null
	 */
	private function localQuery(array $query): ?array {
		foreach (self::REFERENCE_KEYS as $key => $kind) {
			if (is_array($query[$key] ?? null) === false) {
				continue;
			}

			$local = $this->localIds(kind: $kind, references: $query[$key]);
			if ($local === null) {
				return null;
			}

			$query[$key] = $local;
		}

		return $query;
	}//end localQuery()

	/**
	 * The local ids of archived slugs of one kind, or null when one of them is not here.
	 *
	 * @param string       $kind       'register' or 'schema'.
	 * @param array<mixed> $references The slugs.
	 *
	 * @return list<string>|null
	 */
	private function localIds(string $kind, array $references): ?array {
		$local = [];
		foreach (array_values($references) as $reference) {
			$id = $this->local(kind: $kind, reference: self::reference(value: $reference));
			if ($id === null) {
				return null;
			}

			$local[] = $id;
		}

		return $local;
	}//end localIds()

	/**
	 * A view as the archive holds it, its register and schema references as slugs.
	 *
	 * @param View $view The view.
	 *
	 * @return array<string, mixed>
	 */
	private function portable(View $view): array {
		return [
			'name' => $view->getName(),
			'description' => $view->getDescription(),
			'isDefault' => $view->getIsDefault(),
			'query' => $this->portableQuery(query: ($view->getQuery() ?? [])),
			'presentation' => $view->getPresentation(),
		];
	}//end portable()

	/**
	 * A query with its register and schema references as slugs.
	 *
	 * @param array<mixed> $query The stored query.
	 *
	 * @return array<mixed>
	 */
	private function portableQuery(array $query): array {
		foreach (self::REFERENCE_KEYS as $key => $kind) {
			if (is_array($query[$key] ?? null) === true) {
				$query[$key] = array_map(
					fn (mixed $reference): string => $this->slug(kind: $kind, reference: self::reference(value: $reference)),
					array_values($query[$key])
				);
			}
		}

		return $query;
	}//end portableQuery()

	/**
	 * The slug of a register or schema, or the reference as it was when this instance cannot resolve it.
	 *
	 * @param string $kind      'register' or 'schema'.
	 * @param string $reference The id, slug or uuid as stored.
	 *
	 * @return string
	 */
	private function slug(string $kind, string $reference): string {
		$slug = $this->lookup(kind: $kind, reference: $reference)['slug'] ?? null;
		if (is_string($slug) === true && $slug !== '') {
			return $slug;
		}

		return $reference;
	}//end slug()

	/**
	 * The local id of a slug from the archive, or null when this instance does not hold it.
	 *
	 * @param string $kind      'register' or 'schema'.
	 * @param string $reference The slug.
	 *
	 * @return string|null
	 */
	private function local(string $kind, string $reference): ?string {
		if ($reference === '') {
			return null;
		}

		$id = $this->lookup(kind: $kind, reference: $reference)['id'] ?? null;
		if ($id === null) {
			return null;
		}

		return (string)$id;
	}//end local()

	/**
	 * The id and slug of a register or schema, read as the system, or an empty array when it is not here.
	 *
	 * @param string $kind      'register' or 'schema'.
	 * @param string $reference The reference.
	 *
	 * @return array{id?: int|string|null, slug?: string|null}
	 */
	private function lookup(string $kind, string $reference): array {
		try {
			$entity = match ($kind === 'register') {
				true => $this->registers->find(id: $reference, _rbac: false, _multitenancy: false),
				false => $this->schemas->find(id: $reference, _rbac: false, _multitenancy: false),
			};
		} catch (Throwable) {
			return [];
		}

		return ['id' => $entity->getId(), 'slug' => $entity->getSlug()];
	}//end lookup()

	/**
	 * A register or schema reference as a string; a non-scalar is no reference.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string
	 */
	private static function reference(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return '';
	}//end reference()

	/**
	 * An array, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>|null
	 */
	private static function arrayOrNull(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayOrNull()

	/**
	 * A string, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function stringOrNull(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringOrNull()
}//end class
