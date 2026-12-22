<?php

/**
 * OpenRegister audit history object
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Finds the object an audit history is read for and refuses a read that needs a purpose or a route it lacks.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditHistoryObject {
	/**
	 * Reads the history a reader may see.
	 *
	 * @var ObjectHistoryForReadersInterface
	 */
	private readonly ObjectHistoryForReadersInterface $historyForReaders;

	/**
	 * Answers a failed lookup.
	 *
	 * @var AuditLookupFailure
	 */
	private readonly AuditLookupFailure $lookupFailure;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services The audit-trail controller services.
	 */
	public function __construct(AuditTrailControllerServices $services) {
		$this->historyForReaders = $services->readers->historyForReaders;
		$this->lookupFailure = new AuditLookupFailure(services: $services);
	}//end __construct()

	/**
	 * Why an administrator may not read this object's logs: the purpose (DOELBINDING #3976,
	 * as on the audit-trails route) or the object's lookup; null when the page may be read.
	 *
	 * @param ObjectRef                 $ref           The object.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	public function adminLogsRefusal(ObjectRef $ref, ObjectOperationsInterface $objectService): ?JSONResponse {
		$refusal = $this->purposeRefusal(register: (string)$ref->register, schema: (string)$ref->schema);
		if ($refusal !== null) {
			return $refusal;
		}

		$object = $this->historyObjectAt(ref: $ref, objectService: $objectService);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		return null;
	}//end adminLogsRefusal()

	/**
	 * The object of a register/schema-scoped history route, or the error response.
	 *
	 * Sets the register and schema context first, fetches the object by ID/UUID only (no
	 * register/schema filter yet) and answers 404 when it lives elsewhere.
	 *
	 * @param ObjectRef                 $ref           The register, schema and object id of the route.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the error response.
	 */
	private function historyObjectAt(ObjectRef $ref, ObjectOperationsInterface $objectService): ObjectEntity|JSONResponse {
		$register = (string)$ref->register;
		$schema   = (string)$ref->schema;
		$objectService->setRegister(register: $register);
		$objectService->setSchema(schema: $schema);

		$object = $this->historyObject(id: $ref->id, objectService: $objectService);
		if ($object instanceof JSONResponse) {
			return $object;
		}

		if (self::livesAt(object: $object, route: self::resolvedRoute(route: [$register, $schema], objectService: $objectService)) === false) {
			$msg = 'Object does not belong to specified register/schema';
			return new JSONResponse(data: ['message' => $msg], statusCode: 404);
		}

		return $object;
	}//end historyObjectAt()

	/**
	 * The refusal when the caller's purpose does not cover the route's register and schema.
	 *
	 * @param string $register The register of the route.
	 * @param string $schema   The schema of the route.
	 *
	 * @return JSONResponse|null The refusal, or null when the purpose is allowed.
	 */
	public function purposeRefusal(string $register, string $schema): ?JSONResponse {
		try {
			$this->historyForReaders->enforcePurposeOnRoute(register: $register, schema: $schema);
		} catch (PurposeRefusedException $refusal) {
			return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());
		}

		return null;
	}//end purposeRefusal()

	/**
	 * The object whose history an administrator asks for.
	 *
	 * @param string                    $id            The object ID or UUID.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the answer when it cannot be read.
	 */
	private function historyObject(string $id, ObjectOperationsInterface $objectService): ObjectEntity|JSONResponse {
		try {
			$object = (new WriteCause())->asLookup(fn () => $objectService->find(id: $id));
		} catch (MultipleObjectsReturnedException $e) {
			return new JSONResponse(
				data: [
					'message' => sprintf('Identifier "%s" matches more than one object in this register and schema', $id),
					'error' => 'ambiguous-identifier',
				],
				statusCode: 409
			);
		} catch (\Exception $e) {
			return $this->lookupFailure->failed(failure: $e);
		}

		return ($object ?? new JSONResponse(data: ['message' => 'Object not found'], statusCode: 404));
	}//end historyObject()

	/**
	 * Whether an object's stored register and schema are the given ones, ignoring case.
	 *
	 * @param ObjectEntity $object The object.
	 * @param array        $route  The register and schema to compare with.
	 *
	 * @return bool
	 */
	private static function livesAt(ObjectEntity $object, array $route): bool {
		return strtolower((string)$object->getRegister()) === strtolower($route[0])
			&& strtolower((string)$object->getSchema()) === strtolower($route[1]);
	}//end livesAt()

	/**
	 * The ids a route's register and schema resolved to; a part that did not resolve stays as named.
	 *
	 * @param array                     $route         The register and schema on the route.
	 * @param ObjectOperationsInterface $objectService The object service, with the route set.
	 *
	 * @return array The register and schema.
	 */
	private static function resolvedRoute(array $route, ObjectOperationsInterface $objectService): array {
		return [
			(string)($objectService->getCurrentRegisterEntity()?->getId() ?? $route[0]),
			(string)($objectService->getCurrentSchemaEntity()?->getId() ?? $route[1]),
		];
	}//end resolvedRoute()
}//end class
