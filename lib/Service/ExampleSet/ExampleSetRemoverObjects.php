<?php

/**
 * OpenRegister Example Set Remover Objects
 *
 * The collaborators the remover deletes a set's objects with: the register access, the record, the files and the changes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * What the remover deletes a set's objects, files and changes with.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */
final readonly class ExampleSetRemoverObjects {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ExampleSetStore   $store   Register access.
	 * @param ExampleSetRecord  $record  What the install made.
	 * @param ExampleSetFiles   $files   Deletes the files the set attached.
	 * @param ExampleSetChanges $changes Reverts changes to objects the set did not create.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function __construct(
		public ExampleSetStore $store,
		public ExampleSetRecord $record,
		public ExampleSetFiles $files,
		public ExampleSetChanges $changes,
	) {
	}//end __construct()

	/**
	 * Delete one row the install record lists; '' when it is gone, otherwise why not.
	 *
	 * @param array<string, mixed> $entry The record entry: register, schema, id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function deleteRecorded(array $entry): string {
		return $this->store->deleteRecorded(ref: new ObjectRef(register: $entry['register'], schema: $entry['schema'], id: $entry['id']));
	}//end deleteRecorded()

	/**
	 * Delete the listed files of one object; the files that stay, why, and how many are gone.
	 *
	 * @param array<int, array<string, mixed>> $files    The files as the install record holds them (id, name).
	 * @param string                           $objectId The id of the object the files were attached to.
	 *
	 * @return array{left: array<int, array<string, mixed>>, failed: array<int, array{name: string, why: string}>, removed: int}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-what-the-set-wrote-even-in-an-archival-schema-and-says-why-anything-stays-req-exs-022
	 */
	public function deleteListedFiles(array $files, string $objectId): array {
		$result = ['left' => [], 'failed' => [], 'removed' => 0];
		foreach ($files as $file) {
			$why = $this->files->deleteAttached(file: new AttachedFile(id: (string) $file['id'], name: (string) $file['name']), objectId: $objectId);
			if ($why !== '') {
				$result['failed'][] = ['name' => (string) $file['name'], 'why' => $why];
				$result['left'][]   = $file;
				continue;
			}

			$result['removed']++;
		}

		return $result;
	}//end deleteListedFiles()
}//end class
