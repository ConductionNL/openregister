<?php

/**
 * OpenRegister note object route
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

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Resolves the object a notes route names and runs a step on it, answering 404 when it does not resolve.
 *
 * Split out of NotesController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteObjectRoute {
	/**
	 * Constructor.
	 *
	 * @param NotesControllerServices $services The notes services.
	 */
	public function __construct(
		private readonly NotesControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Run an action on the object the path names, translating the shared outcomes.
	 *
	 * An object that cannot be resolved, or that does not exist, answers 404
	 * before the action runs; any other failure is handed to `$failure`. A
	 * `DoesNotExistException` raised by the action itself answers the same 404.
	 *
	 * @param NotePath $path The register, schema and object id.
	 * @param NoteStep $step What to do with the object, and how to answer any other failure.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function run(NotePath $path, NoteStep $step): JSONResponse {
		try {
			$object = $this->object(path: $path);
			if ($object === null) {
				return $this->notFound(what: 'Object');
			}

			return ($step->action)($object);
		} catch (DoesNotExistException $e) {
			return $this->notFound(what: 'Object');
		} catch (Exception $e) {
			return ($step->failure)($e);
		}
	}//end run()

	/**
	 * The journal sheet of the object at a path, or the refusal.
	 *
	 * @param NotePath $path   The register, schema and object the request addressed.
	 * @param mixed    $format The requested format: `pdf`, or anything else for Markdown.
	 *
	 * @return DataDownloadResponse|JSONResponse The Markdown or PDF file, or the refusal.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function journal(NotePath $path, mixed $format): DataDownloadResponse|JSONResponse {
		try {
			$object = $this->object(path: $path);
			if ($object === null) {
				return $this->notFound(what: 'Object');
			}

			return (new NoteJournalDownload(services: $this->services))->of(object: $object, format: $format);
		} catch (DoesNotExistException $e) {
			return $this->notFound(what: 'Object');
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end journal()

	/**
	 * A 404 naming what was not found.
	 *
	 * @param string $what "Object" or "Note".
	 *
	 * @return JSONResponse The 404.
	 */
	private function notFound(string $what): JSONResponse {
		return new JSONResponse(data: ['error' => $what . ' not found'], statusCode: 404);
	}//end notFound()

	/**
	 * Validate that the object exists and return it.
	 *
	 * @param NotePath $path The register, schema and object id
	 *
	 * @return ObjectEntity|null The object or null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-4
	 *
	 * @throws DoesNotExistException When no such object exists. Deliberately propagated rather
	 *                               than caught: every call site already wraps this helper and translates it to a 404.
	 *                               Swallowing it here would collapse "no such object" into the same null this method
	 *                               returns for other reasons, which the caller could no longer tell apart.
	 */
	private function object(NotePath $path): ?ObjectEntity {
		// REGISTER FIRST. `setSchema()` scopes its slug lookup to whatever
		// register is currently set, and ObjectService is reused across many
		// operations in one process — so setting the schema first resolves it
		// against a register LEFT BEHIND by an unrelated call. Measured here:
		// `/objects/dossiq/case/{id}/notes` threw `Schema slug "case" is not
		// carried by register "buildiq"`, an app this request never mentioned.
		// Naming the register first makes the boundary the caller's own.
		$this->services->objectService->setRegister($path->register);
		$this->services->objectService->setSchema($path->schema);
		$this->services->objectService->setObject($path->id);

		return $this->services->objectService->getObject();
	}//end object()
}//end class
