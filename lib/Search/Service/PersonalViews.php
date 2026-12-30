<?php

/**
 * PersonalViews: the views one user holds, read and restored for the user migration.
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

use OCA\OpenRegister\Kernel\Contracts\Search\PersonalViewsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads a user's own views straight from the table by owner, and inserts a restored one, private.
 *
 * The table is read directly because a user migration runs from the command line for
 * what the user holds, not for what a signed-in caller may see.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalViews implements PersonalViewsInterface {

	/**
	 * The views table.
	 */
	private const TABLE = 'openregister_views';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection       $db    Reads the views table.
	 * @param ViewMapperInterface $views Stores a restored view.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ViewMapperInterface $views,
	) {
	}//end __construct()

	/**
	 * The views the user owns, oldest first; none for an empty user id.
	 *
	 * @param string $userId The owner.
	 *
	 * @return list<array{name: string|null, description: string|null, isDefault: bool|null, query: array<mixed>|null, presentation: array<mixed>|null}>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function ownedBy(string $userId): array {
		if ($userId === '') {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('owner', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->orderBy('id', 'ASC');

		return self::viewsOf(result: $qb->executeQuery());
	}//end ownedBy()

	/**
	 * The values of every view a query result holds, in its order; the cursor is closed afterwards.
	 *
	 * @param IResult $result The query result over the views table.
	 *
	 * @return list<array{name: string|null, description: string|null, isDefault: bool|null, query: array<mixed>|null, presentation: array<mixed>|null}>
	 */
	private static function viewsOf(IResult $result): array {
		$views = [];
		while (($row = $result->fetch()) !== false) {
			$views[] = self::values(view: (new View())->withRow(row: $row));
		}

		$result->closeCursor();

		return $views;
	}//end viewsOf()

	/**
	 * Store a private view for the owner; a failure throws.
	 *
	 * @param string               $owner The owner on this instance.
	 * @param array<string, mixed> $view  Name, description, isDefault, query (local ids) and presentation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	#[\Override]
	public function storePrivate(string $owner, array $view): void {
		$entity = new View();
		$entity->setName((string)($view['name'] ?? ''));
		$entity->setDescription(self::stringOrNull(value: ($view['description'] ?? null)));
		$entity->setOwner($owner);
		$entity->setIsPublic(false);
		$entity->setIsDefault(($view['isDefault'] ?? false) === true);
		$entity->setQuery($view['query'] ?? []);
		$entity->setPresentation(self::arrayOrNull(value: ($view['presentation'] ?? null)));
		$this->views->insert($entity);
	}//end storePrivate()

	/**
	 * A view as plain values.
	 *
	 * @param View $view The view.
	 *
	 * @return array{name: string|null, description: string|null, isDefault: bool|null, query: array<mixed>|null, presentation: array<mixed>|null}
	 */
	private static function values(View $view): array {
		return [
			'name' => $view->getName(),
			'description' => $view->getDescription(),
			'isDefault' => $view->getIsDefault(),
			'query' => $view->getQuery(),
			'presentation' => $view->getPresentation(),
		];
	}//end values()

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
