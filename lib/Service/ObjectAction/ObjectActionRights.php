<?php

/**
 * Asks the permission layer whether a right is held.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;

/**
 * The permission questions of an object action.
 */
class ObjectActionRights {

	/**
	 * @param ObjectAccessInterface $permissions Answers the permission questions.
	 */
	public function __construct(
		private readonly ObjectAccessInterface $permissions,
	) {
	}//end __construct()

	/**
	 * Whether the user holds the checked right.
	 *
	 * @param RightCheck  $check  The schema, the right and the object.
	 * @param string|null $userId The acting user.
	 *
	 * @return bool True when they do.
	 */
	public function holds(RightCheck $check, ?string $userId): bool {
		return $this->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $check->schema, action: $check->right))
				->askedBy(userId: $userId, objectOwner: $check->object?->getOwner())
				->about(object: $check->object, register: null)
		);
	}//end holds()

	/**
	 * Whether a self-assign action is named by the schema and the user holds it without owner bypass.
	 *
	 * @param RightCheck  $check  The schema and the object.
	 * @param string      $key    The action key.
	 * @param string|null $userId The acting user.
	 *
	 * @return bool True when it is.
	 */
	public function selfAssignHolds(RightCheck $check, string $key, ?string $userId): bool {
		return $this->selfAssignNamed(schema: $check->schema, key: $key)
			&& $this->permissions->hasPermission(
				ask: (new PermissionAsk(schema: $check->schema, action: $key))
					->askedBy(userId: $userId, objectOwner: null)
					->about(object: $this->withoutOwnership(object: $check->object), register: null)
			);
	}//end selfAssignHolds()

	/**
	 * The object as the permission check sees it for a self-assign: without its owner or owning group.
	 *
	 * A private-scope object admits its owner and its owning group for every
	 * action; for a self-assign that would let owning the object grant it.
	 *
	 * @param ObjectEntity|null $object The object, or null for a selection.
	 *
	 * @return ObjectEntity|null A copy without owner and owning group.
	 */
	private function withoutOwnership(?ObjectEntity $object): ?ObjectEntity {
		if ($object === null) {
			return null;
		}

		$probe = clone $object;
		$probe->setOwner(null);
		$authorization = $probe->getAuthorization();
		if (is_array($authorization) === true) {
			unset($authorization[ObjectAccessInterface::OWNER_GROUP_KEY]);
			$probe->setAuthorization($authorization);
		}

		return $probe;
	}//end withoutOwnership()

	/**
	 * Whether the schema names this self-assign action in a rule or in a matrix row, its app rows included.
	 *
	 * @param Schema $schema The schema.
	 * @param string $key    The action key.
	 *
	 * @return bool True when a rule or a row grants it by name.
	 */
	private function selfAssignNamed(Schema $schema, string $key): bool {
		$authorization = ($schema->getAuthorization() ?? []);
		if (empty($authorization[$key]) === false) {
			return true;
		}

		$matrix = ($authorization[ObjectAccessInterface::MATRIX_KEY] ?? null);
		if (is_array($matrix) === false) {
			return false;
		}

		return $this->rowsName(rows: ($this->permissions->matrixWithAppRows(schema: $schema, matrix: $matrix)['rows'] ?? null), key: $key);
	}//end selfAssignNamed()

	/**
	 * Whether any declared matrix row grants this action.
	 *
	 * @param mixed  $rows The declared rows.
	 * @param string $key  The action key.
	 *
	 * @return bool True when a row names it.
	 */
	private function rowsName(mixed $rows, string $key): bool {
		if (is_array($rows) === false) {
			return false;
		}

		foreach ($rows as $row) {
			if (is_array($row) === false) {
				continue;
			}

			$actions = array_map(static fn ($action): string => trim((string)$action), (array)($row['actions'] ?? []));
			if (in_array($key, $actions, true) === true) {
				return true;
			}
		}

		return false;
	}//end rowsName()

}//end class
