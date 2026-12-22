<?php

/**
 * MigrationPackOperations — runs a migration pack operation and answers a refusal as a response.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Exception\MigrationPackRefusedException;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackErrorResponderInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackImportResult;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\PackRevision;
use OCA\OpenRegister\Service\MigrationPackServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * The write and preview operations of MigrationPacksController.
 *
 * Each returns the result, or the error response that answers the refusal or
 * failure, so the controller only decides authorisation and the success shape.
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */
final class MigrationPackOperations {
	/**
	 * Constructor.
	 *
	 * @param MigrationPacksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		private readonly MigrationPacksControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Find a pack, or answer that it does not exist.
	 *
	 * @param int $id The pack id.
	 *
	 * @return MigrationPack|JSONResponse
	 */
	public function find(int $id): MigrationPack|JSONResponse {
		try {
			return $this->services->service->find(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->services->errors->notFound();
		}
	}//end find()

	/**
	 * Import an uploaded definition.
	 *
	 * @param IRequest $request The request carrying the upload.
	 * @param string   $userId  The importing administrator.
	 *
	 * @return MigrationPackImportResult|JSONResponse
	 */
	public function import(IRequest $request, string $userId): MigrationPackImportResult|JSONResponse {
		try {
			$definition = $this->services->requestReader->uploadedDefinition(request: $request);
			return $this->services->service->importDefinition(definition: $definition, ownerUid: $userId);
		} catch (MigrationPackRefusedException $e) {
			return $this->services->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->services->errors->unexpected(action: 'import', exception: $e);
		}
	}//end import()

	/**
	 * Create a pack from the request body.
	 *
	 * @param IRequest $request The request.
	 * @param string   $userId  The creating administrator.
	 *
	 * @return MigrationPack|JSONResponse
	 */
	public function create(IRequest $request, string $userId): MigrationPack|JSONResponse {
		try {
			$definition = $this->services->requestReader->definition(request: $request);
			return $this->services->service->create(definition: $definition, ownerUid: $userId);
		} catch (MigrationPackRefusedException $e) {
			return $this->services->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->services->errors->unexpected(action: 'create', exception: $e);
		}
	}//end create()

	/**
	 * Revise a pack from the request body.
	 *
	 * @param IRequest $request The request.
	 * @param int      $id      The pack id.
	 *
	 * @return MigrationPack|JSONResponse
	 */
	public function revise(IRequest $request, int $id): MigrationPack|JSONResponse {
		try {
			return $this->services->service->revise(id: $id, revision: $this->revision(request: $request));
		} catch (DoesNotExistException $e) {
			return $this->services->errors->notFound();
		} catch (MigrationPackRefusedException $e) {
			return $this->services->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->services->errors->unexpected(action: 'update', exception: $e, context: ['id' => $id]);
		}
	}//end revise()

	/**
	 * The revision the request body asks for.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return PackRevision
	 */
	private function revision(IRequest $request): PackRevision {
		$reader   = $this->services->requestReader;
		$expected = $reader->expectedUpdatedAt(request: $request);

		return new PackRevision(
			definition: $reader->definition(request: $request),
			expectedUpdatedAt: $expected?->getTimestamp()
		);
	}//end revision()

	/**
	 * Delete a pack.
	 *
	 * @param int $id The pack id.
	 *
	 * @return MigrationPack|JSONResponse
	 */
	public function delete(int $id): MigrationPack|JSONResponse {
		try {
			return $this->services->service->delete(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->services->errors->notFound();
		} catch (Throwable $e) {
			return $this->services->errors->unexpected(action: 'delete', exception: $e, context: ['id' => $id]);
		}
	}//end delete()

	/**
	 * Map the sample rows of the request through a definition.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return JSONResponse The mapped rows, or the error response.
	 */
	public function preview(IRequest $request): JSONResponse {
		try {
			$input   = $this->services->requestReader->previewInput(request: $request);
			$results = $this->services->service->previewRows(definition: $input['definition'], rows: $input['rows']);
		} catch (MigrationPackRefusedException $e) {
			return $this->services->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->services->errors->unexpected(action: 'preview', exception: $e);
		}

		return new JSONResponse(data: ['rows' => $results]);
	}//end preview()
}//end class
