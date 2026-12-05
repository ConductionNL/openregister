<?php

/**
 * InstanceFileCollector: the files attached to a register's objects, for a portable set.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCP\Files\File;
use Throwable;

/**
 * Reads the files of each exported object into the set, base64 encoded, with
 * a per-file outcome (D-5).
 *
 * A file larger than the per-file ceiling is left out and reported as
 * skipped rather than silently missing; an object whose files cannot be read
 * is reported as failed while the other objects' files are still collected.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
class InstanceFileCollector {

	/**
	 * The largest file carried in a set, in bytes.
	 *
	 * @var int
	 */
	public const MAX_FILE_BYTES = 26214400;

	/**
	 * Constructor.
	 *
	 * @param ObjectFileCarrierInterface $files Lists an object's files.
	 */
	public function __construct(
		private readonly ObjectFileCarrierInterface $files,
	) {
	}//end __construct()

	/**
	 * The files of the given exported objects, by object uuid, and one outcome per file.
	 *
	 * @param list<mixed> $objects  The objects as the configuration export wrote them.
	 * @param string      $register The register's name in the set, for the outcome.
	 *
	 * @return array{0: array<string, list<array{name: string, mimeType: string, size: int, content: string}>>, 1: list<array<string, mixed>>}
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function collect(array $objects, string $register): array {
		$collected = [];
		$outcome   = [];
		foreach ($objects as $object) {
			$uuid = self::uuidOf(object: $object);
			if ($uuid === null) {
				continue;
			}

			try {
				$nodes = $this->files->filesOf($uuid);
			} catch (Throwable $error) {
				$outcome[] = ['register' => $register, 'object' => $uuid, 'status' => 'failed', 'error' => $error->getMessage()];
				continue;
			}

			foreach ($nodes as $node) {
				[$entry, $row] = $this->read(node: $node, register: $register, uuid: $uuid);
				$outcome[]     = $row;
				if ($entry !== null) {
					$collected[$uuid][] = $entry;
				}
			}
		}//end foreach

		return [$collected, $outcome];
	}//end collect()

	/**
	 * The uuid an exported object carries in its `@self` block.
	 *
	 * @param mixed $object The exported object.
	 *
	 * @return string|null The uuid, or null when it has none.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public static function uuidOf(mixed $object): ?string {
		if (is_array($object) === false || is_array($object['@self'] ?? null) === false) {
			return null;
		}

		$uuid = ($object['@self']['id'] ?? $object['@self']['uuid'] ?? null);
		if (is_string($uuid) === false || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidOf()

	/**
	 * One file as a set entry, with its outcome.
	 *
	 * @param File   $node     The file.
	 * @param string $register The register's name in the set.
	 * @param string $uuid     The object's uuid.
	 *
	 * @return array{0: array{name: string, mimeType: string, size: int, content: string}|null, 1: array<string, mixed>}
	 */
	private function read(File $node, string $register, string $uuid): array {
		$row = ['register' => $register, 'object' => $uuid, 'file' => $node->getName()];
		try {
			$size = (int)$node->getSize();
			if ($size > self::MAX_FILE_BYTES) {
				return [null, $row + ['status' => 'skipped', 'reason' => 'larger than '.self::MAX_FILE_BYTES.' bytes']];
			}

			$entry = [
				'name'     => $node->getName(),
				'mimeType' => $node->getMimeType(),
				'size'     => $size,
				'content'  => base64_encode($node->getContent()),
			];
		} catch (Throwable $error) {
			return [null, $row + ['status' => 'failed', 'error' => $error->getMessage()]];
		}

		return [$entry, $row + ['status' => 'exported']];
	}//end read()
}//end class
