<?php

/**
 * OpenRegister AnonymizationPlanner
 *
 * Checks that a file may be anonymised and picks the entities to replace under the requested redaction profile.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Kernel\Contracts\RedactionProfileApplierInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * AnonymizationPlanner
 *
 * Checks that a file may be anonymised and picks the entities to replace under the requested redaction profile.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
class AnonymizationPlanner {

	/**
	 * The stored entity rows.
	 *
	 * @var EntityRelationRedactionReadsInterface
	 */
	private readonly EntityRelationRedactionReadsInterface $entityRelationReads;

	/**
	 * The redaction profiles; null when the policy is not wired.
	 *
	 * @var RedactionProfileApplierInterface|null
	 */
	private readonly ?RedactionProfileApplierInterface $profiles;

	/**
	 * Whether the caller may open or add beside a file.
	 *
	 * @var CallerFileAccess
	 */
	private readonly CallerFileAccess $fileAccess;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor
	 *
	 * @param IRequest                   $request  The request, which carries the policy context.
	 * @param FileTextControllerServices $services The services the controller was built with.
	 */
	public function __construct(
		private readonly IRequest $request,
		FileTextControllerServices $services,
	) {
		$this->entityRelationReads  = $services->mappers->entityRelationReads;
		$this->profiles             = $services->domain->profiles;
		$this->logger               = $services->session->logger;
		$this->fileAccess           = new CallerFileAccess(
			fileReadScope: $services->domain->scopes->read,
			userSession: $services->session->userSession,
			rootFolder: $services->platform->rootFolder,
			fileChangeScope: $services->domain->scopes->change
		);
	}//end __construct()

	/**
	 * Check that a file may be anonymised and pick the entities to replace under the requested profile.
	 *
	 * @param int       $fileId   The file id.
	 * @param File|null $fileNode The file node.
	 *
	 * @return JSONResponse|array The refusal, or [entities, profile].
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function plan(int $fileId, ?File $fileNode): JSONResponse|array {
		$refusal = $this->anonymizeRefusal(fileNode: $fileNode);
		if ($refusal !== null) {
			return $refusal;
		}

		// The anonymised copy is a new file in the original's folder, so an
		// object's file needs the object's addFiles right, not only read.
		if ($this->fileAccess->objectAllowsAddingBeside(fileId: $fileId) === false) {
			return $this->anonymizeFailure(message: 'You may not add files to this file\'s folder', statusCode: Http::STATUS_FORBIDDEN);
		}

		return $this->detectedPlan(entities: $this->anonymizationEntities(fileId: $fileId));
	}//end plan()

	/**
	 * The plan for a file's detected entities, or the refusal when none were detected.
	 *
	 * @param array<int, array<string, mixed>> $entities The detected entities.
	 *
	 * @return JSONResponse|array The refusal, or [entities, profile].
	 */
	private function detectedPlan(array $entities): JSONResponse|array {
		if ($entities === []) {
			return $this->anonymizeFailure(
				message: 'No entities detected in this file. Run text extraction first.',
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->profiledPlan(entities: $entities);
	}//end detectedPlan()

	/**
	 * The entities the requested redaction profile replaces, with the profile, or the refusal.
	 *
	 * @param array<int, array<string, mixed>> $entities The detected entities.
	 *
	 * @return JSONResponse|array The refusal (unknown profile, or nothing left to replace), or [entities, profile].
	 */
	private function profiledPlan(array $entities): JSONResponse|array {
		try {
			[$entities, $profile] = $this->underProfile(entities: $entities);
		} catch (InvalidArgumentException $unknownProfile) {
			return $this->anonymizeFailure(message: $unknownProfile->getMessage(), statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		if ($entities === []) {
			return $this->anonymizeFailure(
				message: 'The redaction profile keeps every entity in this file visible; nothing to replace.',
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return [$entities, $profile];
	}//end profiledPlan()

	/**
	 * The response that refuses an anonymisation before it starts, if any.
	 *
	 * @param File|null $fileNode The file to anonymise, null when it was not found.
	 *
	 * @return JSONResponse|null 404 for a missing file, 400 for an anonymised copy, null to proceed.
	 */
	private function anonymizeRefusal(?File $fileNode): ?JSONResponse {
		if ($fileNode === null) {
			return $this->anonymizeFailure(message: 'File not found', statusCode: Http::STATUS_NOT_FOUND);
		}

		if (strpos($fileNode->getName(), '_anonymized') !== false) {
			return $this->anonymizeFailure(message: 'File is already anonymized', statusCode: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end anonymizeRefusal()

	/**
	 * A failed anonymisation response.
	 *
	 * @param string $message    The message for the caller.
	 * @param int    $statusCode The HTTP status.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function anonymizeFailure(string $message, int $statusCode): JSONResponse {
		return new JSONResponse(data: ['success' => false, 'message' => $message], statusCode: $statusCode);
	}//end anonymizeFailure()

	/**
	 * The entities under the redaction profile this call runs with, and that profile.
	 *
	 * The profile comes from the request's `policyContext` (`profile`, `documentType`),
	 * else a binding or the organisation default; without the redaction policy wired
	 * the entities stand as they are.
	 *
	 * @param array<int, array<string, mixed>> $entities The reviewed entities.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>|null}
	 *
	 * @throws InvalidArgumentException When the call names an unknown profile or two profiles bind its type.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	private function underProfile(array $entities): array {
		$profiles = $this->profiles;
		if ($profiles === null) {
			return [$entities, null];
		}

		$applied = $profiles->apply(entities: $entities, policyContext: (new PolicyContextParam())->from(request: $this->request));

		return [$applied['entities'], $applied['profile']];
	}//end underProfile()

	/**
	 * The detected entities of a file, one per distinct value, in the shape anonymizeDocument expects.
	 *
	 * Rows the operator flagged with skip_anonymization=true are excluded by the mapper.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return array<int, array{text: string, entityType: string, key: string}> The entities.
	 */
	private function anonymizationEntities(int $fileId): array {
		$entities        = [];
		$processedValues = [];
		foreach ($this->entityRelationReads->findEntitiesForAnonymization($fileId) as $entity) {
			$value = $entity['entity_value'];
			if (isset($processedValues[$value]) === true) {
				continue;
			}

			$processedValues[$value] = true;
			$entities[] = self::anonymizationEntity(entity: $entity);
		}

		$this->logEntitiesFound(fileId: $fileId, entities: $entities);

		return $entities;
	}//end anonymizationEntities()

	/**
	 * Log how many entities a file has to anonymise, when it has any.
	 *
	 * @param int                              $fileId   The file id.
	 * @param array<int, array<string, mixed>> $entities The entities.
	 *
	 * @return void
	 */
	private function logEntitiesFound(int $fileId, array $entities): void {
		if ($entities === []) {
			return;
		}

		$this->logger->debug(
			message: '[FileTextController] Found entities to anonymize',
			context: ['file' => __FILE__, 'line' => __LINE__, 'file_id' => $fileId, 'entity_count' => count($entities)]
		);
	}//end logEntitiesFound()

	/**
	 * One stored entity row as the anonymiser takes it: text, type, policy match and a stable key.
	 *
	 * @param array<string, mixed> $entity The row: entity_value, entity_type and optionally policy_match.
	 *
	 * @return array{text: string, entityType: string, policyMatch: mixed, key: string}
	 */
	private static function anonymizationEntity(array $entity): array {
		$value = $entity['entity_value'];

		return [
			'text'       => $value,
			'entityType' => $entity['entity_type'],
			'policyMatch' => ($entity['policy_match'] ?? null),
			// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
			'key'        => substr(md5($value . $entity['entity_type']), 0, 8),
		];
	}//end anonymizationEntity()

}//end class
