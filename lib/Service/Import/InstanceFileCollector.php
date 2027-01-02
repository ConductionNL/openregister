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
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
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
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	public function collect(array $objects, string $register): array {
		$collected = [];
		$outcome   = [];
		foreach ($this->uuidsOf(objects: $objects) as $uuid) {
			[$entries, $rows] = $this->collectOne(uuid: $uuid, register: $register);
			$outcome = array_merge($outcome, $rows);
			foreach ($entries as $entry) {
				$collected[$uuid][] = $entry;
			}
		}

		return [$collected, $outcome];
	}//end collect()

	/**
	 * The uuid of each exported object that carries one, in order.
	 *
	 * @param list<mixed> $objects The objects as the configuration export wrote them.
	 *
	 * @return list<string> The uuids.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExportedObjectUuid::of is a stateless reader over its argument.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	private function uuidsOf(array $objects): array {
		$uuids = [];
		foreach ($objects as $object) {
			$uuid = ExportedObjectUuid::of(object: $object);
			if ($uuid !== null) {
				$uuids[] = $uuid;
			}
		}

		return $uuids;
	}//end uuidsOf()

	/**
	 * One object's files as set entries, with one outcome per file, or one failed outcome when its files
	 * cannot be listed.
	 *
	 * @param string $uuid     The object's uuid.
	 * @param string $register The register's name in the set.
	 *
	 * @return array{0: list<array{name: string, mimeType: string, size: int, content: string}>, 1: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	private function collectOne(string $uuid, string $register): array {
		try {
			$nodes = $this->files->filesOf($uuid);
		} catch (Throwable $error) {
			return [[], [['register' => $register, 'object' => $uuid, 'status' => 'failed', 'error' => $error->getMessage()]]];
		}

		return $this->readAll(nodes: $nodes, owner: ['register' => $register, 'object' => $uuid]);
	}//end collectOne()

	/**
	 * Read every file of one object.
	 *
	 * @param list<File>                              $nodes The object's files.
	 * @param array{register: string, object: string} $owner The register's name in the set and the object's uuid.
	 *
	 * @return array{0: list<array{name: string, mimeType: string, size: int, content: string}>, 1: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	private function readAll(array $nodes, array $owner): array {
		$entries = [];
		$rows    = [];
		foreach ($nodes as $node) {
			[$entry, $row] = $this->read(node: $node, register: $owner['register'], uuid: $owner['object']);
			$rows[]        = $row;
			if ($entry !== null) {
				$entries[] = $entry;
			}
		}

		return [$entries, $rows];
	}//end readAll()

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

			$entry = self::entry(node: $node, size: $size);
		} catch (Throwable $error) {
			return [null, $row + ['status' => 'failed', 'error' => $error->getMessage()]];
		}

		return [$entry, $row + ['status' => 'exported']];
	}//end read()

	/**
	 * One file's set entry, its content base64-encoded.
	 *
	 * @param File $node The file.
	 * @param int  $size Its size in bytes.
	 *
	 * @return array{name: string, mimeType: string, size: int, content: string}
	 */
	private static function entry(File $node, int $size): array {
		return [
			'name'     => $node->getName(),
			'mimeType' => $node->getMimeType(),
			'size'     => $size,
			'content'  => base64_encode($node->getContent()),
		];
	}//end entry()
}//end class
