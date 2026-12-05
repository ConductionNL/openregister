<?php

/**
 * The walk up a file's folders that finds the object folder it sits in.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

use Generator;
use OCA\OpenRegister\Formats\UuidFormat;
use OCP\Files\Node;
use Throwable;

/**
 * Reads a node's ancestry for FrozenNodeWriteListener: the nearest stored node, and the nearest ancestor named like a UUID.
 *
 * Holds no state and touches nothing but the nodes it is given. A node that
 * cannot be read ends the walk instead of failing it.
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
 */
final class OwnerFolderWalk {

	/**
	 * How far up from a node the owner search climbs.
	 *
	 * Object folders sit directly under a register folder; a few levels of
	 * subfolders inside an object folder are allowed for, no more.
	 *
	 * @var integer
	 */
	public const MAX_DEPTH = 8;

	/**
	 * The node itself or, when it is not stored yet, its nearest existing ancestor, with its owner and id.
	 *
	 * @param Node $node The node about to change.
	 *
	 * @return array{owner: \OCP\IUser|null, id: int, exact: bool}|null The stored node's owner and id; null when none is found.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
	 */
	public function nearestStored(Node $node): ?array {
		$current = $node;
		for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
			try {
				return ['owner' => $current->getOwner(), 'id' => $current->getId(), 'exact' => ($depth === 0)];
			} catch (Throwable $e) {
				// Not stored yet: the nearest existing ancestor decides.
				$current = $this->parentOf(node: $current);
			}

			if ($current === null) {
				return null;
			}
		}

		return null;
	}//end nearestStored()

	/**
	 * The nearest ancestor of a node named like a UUID, with its folder id.
	 *
	 * @param Node $node        The node.
	 * @param bool $includeSelf Whether the node itself may be the owner folder (a node standing for a not-yet-existing child).
	 *
	 * @return array{uuid: string, folderId: int|string}|null The candidate, or null when no ancestor qualifies.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag names where the walk starts (the node or its parent), not a second behaviour.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
	 */
	public function candidateOwnerFolder(Node $node, bool $includeSelf = false): ?array {
		$first = $node;
		if ($includeSelf === false) {
			$first = $this->parentOf(node: $node);
		}

		foreach ($this->ancestry(first: $first) as $folder) {
			$verdict = $this->ownerFolderVerdict(folder: $folder);
			if ($verdict !== false) {
				return $verdict;
			}
		}

		return null;
	}//end candidateOwnerFolder()

	/**
	 * The folders the owner search visits, from the first upwards, at most MAX_DEPTH of them.
	 *
	 * A generator, so a parent is only read when the search goes on climbing.
	 *
	 * @param Node|null $first The first folder, or null when there is none.
	 *
	 * @return Generator<int, Node> The folders, nearest first; it ends at a parent that cannot be read.
	 */
	private function ancestry(?Node $first): Generator {
		$current = $first;
		for ($depth = 1; $current !== null; $depth++) {
			yield $current;
			if ($depth === self::MAX_DEPTH) {
				return;
			}

			$current = $this->parentOf(node: $current);
		}
	}//end ancestry()

	/**
	 * Whether this folder ends the owner search, and with what.
	 *
	 * @param Node $folder A folder on the way up.
	 *
	 * @return array{uuid: string, folderId: int}|false|null The candidate when the folder is named like a UUID;
	 *     null when the search stops without one; false to climb on.
	 */
	private function ownerFolderVerdict(Node $folder): array|false|null {
		try {
			$name = $folder->getName();
		} catch (Throwable $e) {
			return null;
		}

		if (UuidFormat::isCanonical(value: $name) === true) {
			return $this->ownerFolderCandidate(folder: $folder, uuid: $name);
		}

		if ($name === 'files' || $name === '') {
			return null;
		}

		return false;
	}//end ownerFolderVerdict()

	/**
	 * A folder named like a UUID as an owner candidate.
	 *
	 * @param Node   $folder The folder.
	 * @param string $uuid   Its name.
	 *
	 * @return array{uuid: string, folderId: int}|null The candidate, or null when the folder has no id.
	 */
	private function ownerFolderCandidate(Node $folder, string $uuid): ?array {
		try {
			return ['uuid' => $uuid, 'folderId' => (int)$folder->getId()];
		} catch (Throwable $e) {
			return null;
		}
	}//end ownerFolderCandidate()

	/**
	 * The node's parent, or null when it cannot be read.
	 *
	 * @param Node $node The node.
	 *
	 * @return Node|null The parent.
	 */
	private function parentOf(Node $node): ?Node {
		try {
			return $node->getParent();
		} catch (Throwable $e) {
			return null;
		}
	}//end parentOf()
}//end class
