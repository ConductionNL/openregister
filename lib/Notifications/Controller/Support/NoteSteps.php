<?php

/**
 * OpenRegister note steps
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The step each notes endpoint runs on the object its route names, and how it answers a failure.
 *
 * Split out of NotesController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteSteps {
	/**
	 * Adds notes.
	 *
	 * @var NoteCreation
	 */
	private readonly NoteCreation $creation;

	/**
	 * Edits, locks and deletes notes.
	 *
	 * @var NoteEditing
	 */
	private readonly NoteEditing $editing;

	/**
	 * Reads notes and their versions.
	 *
	 * @var NoteReading
	 */
	private readonly NoteReading $reading;

	/**
	 * Answers failures.
	 *
	 * @var NoteFailures
	 */
	private readonly NoteFailures $failures;

	/**
	 * Constructor.
	 *
	 * @param NotesControllerServices $services The notes services.
	 */
	public function __construct(NotesControllerServices $services) {
		$guard          = new NoteVisibilityGuard(services: $services);
		$this->creation = new NoteCreation(services: $services, guard: $guard);
		$this->editing  = new NoteEditing(services: $services, guard: $guard);
		$this->reading  = new NoteReading(services: $services);
		$this->failures = new NoteFailures();
	}//end __construct()

	/**
	 * List the object's notes the caller may read.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return NoteStep The step.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function list(array $params): NoteStep {
		return new NoteStep(
			action: fn (ObjectEntity $object): JSONResponse => $this->reading->list(object: $object, params: $params),
			failure: $this->failures->with(status: 500)
		);
	}//end list()

	/**
	 * Add a note to the object.
	 *
	 * @param NotePath             $path The route path the object was addressed by.
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return NoteStep The step.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function create(NotePath $path, array $data): NoteStep {
		return new NoteStep(
			action: fn (ObjectEntity $object): JSONResponse => $this->creation->create(target: new AddressedObject(object: $object, path: $path), data: $data),
			failure: $this->failures->with(status: 400)
		);
	}//end create()

	/**
	 * Update one of the object's notes.
	 *
	 * @param int                  $noteId The note.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return NoteStep The step.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function update(int $noteId, array $data): NoteStep {
		return new NoteStep(
			action: fn (ObjectEntity $object): JSONResponse => $this->editing->update(target: new ObjectNote(object: $object, noteId: $noteId), data: $data),
			failure: $this->failures->ofWrite()
		);
	}//end update()

	/**
	 * List what one of the object's notes used to say.
	 *
	 * @param int $noteId The note.
	 *
	 * @return NoteStep The step.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function versions(int $noteId): NoteStep {
		return new NoteStep(
			action: fn (ObjectEntity $object): JSONResponse => $this->reading->versions(object: $object, noteId: $noteId),
			failure: $this->failures->with(status: 400)
		);
	}//end versions()

	/**
	 * Delete one of the object's notes.
	 *
	 * @param int $noteId The note.
	 *
	 * @return NoteStep The step.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function destroy(int $noteId): NoteStep {
		return new NoteStep(
			action: fn (ObjectEntity $object): JSONResponse => $this->editing->destroy(object: $object, noteId: $noteId),
			failure: $this->failures->ofWrite()
		);
	}//end destroy()

	/**
	 * Lock one of the object's notes.
	 *
	 * @param int $noteId The note.
	 *
	 * @return NoteStep The step.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function lock(int $noteId): NoteStep {
		return new NoteStep(
			action: fn (ObjectEntity $object): JSONResponse => $this->editing->lock(object: $object, noteId: $noteId),
			failure: $this->failures->ofWrite()
		);
	}//end lock()
}//end class
