<?php

/**
 * OpenRegister archival nomination desk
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

use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Recomputes and reclassifies the archival nomination of a record, and records the act.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class ArchivalNominationDesk {
	use ArchivalRepliesTrait;

	/**
	 * Derives and writes an archival nomination.
	 *
	 * @var ArchivalNominationServiceInterface
	 */
	private readonly ArchivalNominationServiceInterface $nominations;

	/**
	 * Object mapper.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectMapper;

	/**
	 * Loads the schema a nomination is derived from.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Constructor.
	 *
	 * @param ArchivalAccess            $access   Who is calling, and the audit line.
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(
		private readonly ArchivalAccess $access,
		ArchivalControllerServices $services,
	) {
		$this->nominations = $services->nomination->nominations;
		$this->objectMapper = $services->mappers->objectMapper;
		$this->schemaMapper = $services->mappers->schemaMapper;
	}//end __construct()

	/**
	 * Recompute a record's nomination on an archivist's say-so.
	 *
	 * @param string $id     The record's uuid.
	 * @param string $reason Why it is recomputed.
	 *
	 * @return JSONResponse The nomination, or the refusal.
	 */
	public function recomputeFor(string $id, string $reason): JSONResponse {
		$authCheck = $this->access->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		if (trim($reason) === '') {
			return self::error(error: 'Recomputing a nomination is recorded, so a reason is required', status: Http::STATUS_BAD_REQUEST);
		}

		$subject = $this->nominationSubject(id: $id);
		if ($subject === null) {
			return self::error(error: 'Record not found', status: Http::STATUS_NOT_FOUND);
		}

		return $this->recompute(subject: $subject, reason: $reason);
	}//end recomputeFor()

	/**
	 * Set or clear a record's selectielijst category.
	 *
	 * @param string      $id             The record's uuid.
	 * @param mixed       $classification The `classification` parameter.
	 * @param string|null $reason         The `reason` parameter, when it is text.
	 *
	 * @return JSONResponse The new category and nomination, or the refusal.
	 */
	public function classifyFor(string $id, mixed $classification, ?string $reason): JSONResponse {
		$refusal = $this->refuseClassification(classification: $classification, reason: $reason);
		if ($refusal !== null) {
			return $refusal;
		}

		$subject = $this->nominationSubject(id: $id);
		if ($subject === null) {
			return self::error(error: 'Record not found', status: Http::STATUS_NOT_FOUND);
		}

		return $this->reclassify(subject: $subject, category: self::categoryOf(classification: $classification), reason: trim((string) $reason));
	}//end classifyFor()

	/**
	 * Why a classification change is refused: not an archivist, no reason, or not a category.
	 *
	 * @param mixed       $classification The `classification` parameter.
	 * @param string|null $reason         The `reason` parameter, when it is text.
	 *
	 * @return JSONResponse|null The refusal, or null when the change may be made.
	 */
	private function refuseClassification(mixed $classification, ?string $reason): ?JSONResponse {
		$refusal = $this->access->requireArchivistWithReason(
			reason: $reason,
			missing: 'Changing a record\'s classification is recorded, so a reason is required'
		);
		if ($refusal !== null) {
			return $refusal;
		}

		if ($classification !== null && is_string($classification) === false) {
			return self::error(error: 'The classification must be a selectielijst category (text) or null', status: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end refuseClassification()

	/**
	 * The selectielijst category a `classification` parameter sets.
	 *
	 * @param string|null $classification The parameter.
	 *
	 * @return string|null The trimmed category, or null to clear it.
	 */
	private static function categoryOf(?string $classification): ?string {
		if ($classification === null || trim($classification) === '') {
			return null;
		}

		return trim($classification);
	}//end categoryOf()

	/**
	 * Assign the category, persist the record and record the act.
	 *
	 * @param ArchivalNominationSubject $subject  The record and its schema.
	 * @param string|null               $category The category, or null to remove the assignment.
	 * @param string                    $reason   Why it changes.
	 *
	 * @return JSONResponse 200 with the classification and nomination, 400 for an unknown category, 409 for a schema that does not archive.
	 */
	private function reclassify(ArchivalNominationSubject $subject, ?string $category, string $reason): JSONResponse {
		$request = new NominationRecompute(object: $subject->object, schema: $subject->schema, actor: $this->access->currentUserId(), reason: $reason);
		$nomination = $this->reclassifiedNomination(request: $request, category: $category);
		if ($nomination instanceof JSONResponse) {
			return $nomination;
		}

		$failure = $this->saveReclassified(subject: $subject);
		if ($failure !== null) {
			return $failure;
		}

		$context = ['classification' => $category] + self::nominationAuditContext(nomination: $nomination, reason: $reason);
		$this->access->recordAudit(object: $subject->object, action: 'archival.classification_changed', context: $context);

		return new JSONResponse(data: ['classification' => $category, 'nomination' => $nomination], statusCode: Http::STATUS_OK);
	}//end reclassify()

	/**
	 * The record's nomination under its new classification, or why it cannot be set.
	 *
	 * A schema that declares no archiving leaves the record's retention as it was.
	 *
	 * @param NominationRecompute $request  The record, its schema, the actor and the reason.
	 * @param string|null         $category The new category, or null to clear it.
	 *
	 * @return array|JSONResponse The nomination, or the refusal.
	 */
	private function reclassifiedNomination(NominationRecompute $request, ?string $category): array|JSONResponse {
		$before = $request->object->getRetention();
		try {
			$nomination = $this->nominations->reclassify(request: $request, classification: $category);
		} catch (ValidationException $e) {
			return self::error(error: $e->getMessage(), status: Http::STATUS_BAD_REQUEST);
		}

		if (self::isNotApplicable(nomination: $nomination) === true) {
			$request->object->setRetention($before);
			return self::notClassifiable();
		}

		return $nomination;
	}//end reclassifiedNomination()

	/**
	 * The refusal to classify a record whose schema declares no archiving.
	 *
	 * @return JSONResponse A 409.
	 */
	private static function notClassifiable(): JSONResponse {
		return self::error(
			error: 'This schema declares no archiving, so the record has no classification to set',
			status: Http::STATUS_CONFLICT
		);
	}//end notClassifiable()

	/**
	 * Load the record and its schema, bypassing RBAC as the recompute always has.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return ArchivalNominationSubject|null The record and its schema, or null when either does not load.
	 */
	private function nominationSubject(string $id): ArchivalNominationSubject|null {
		try {
			$object = $this->objectMapper->find($id, null, null, false, false, false);
			$schema = $this->schemaMapper->find(id: (string)$object->getSchema());
		} catch (Throwable $e) {
			return null;
		}

		return new ArchivalNominationSubject(id: $id, object: $object, schema: $schema);
	}//end nominationSubject()

	/**
	 * Rederive the nomination, persist the record and record the act.
	 *
	 * @param ArchivalNominationSubject $subject The record and its schema.
	 * @param string                    $reason  Why the nomination is recomputed.
	 *
	 * @return JSONResponse 200 with the nomination, 409 for a schema that does not archive, 500 on failure.
	 */
	private function recompute(ArchivalNominationSubject $subject, string $reason): JSONResponse {
		$nomination = $this->recomputedNomination(subject: $subject, reason: $reason);
		if ($nomination instanceof JSONResponse) {
			return $nomination;
		}

		$this->access->recordAudit(
			object: $subject->object,
			action: 'archival.nomination_recomputed',
			context: self::nominationAuditContext(nomination: $nomination, reason: $reason)
		);

		return new JSONResponse(data: ['nomination' => $nomination], statusCode: Http::STATUS_OK);
	}//end recompute()

	/**
	 * Whether a nomination says the schema declares no archiving.
	 *
	 * @param array<string, mixed> $nomination The nomination.
	 *
	 * @return bool
	 */
	private static function isNotApplicable(array $nomination): bool {
		return ($nomination['status'] ?? null) === ArchivalNominationServiceInterface::STATUS_NOT_APPLICABLE;
	}//end isNotApplicable()

	/**
	 * The audit context of a nomination change: its status, rule and the stated reason.
	 *
	 * @param array<string, mixed> $nomination The nomination.
	 * @param string               $reason     Why it changed.
	 *
	 * @return array<string, mixed>
	 */
	private static function nominationAuditContext(array $nomination, string $reason): array {
		return [
			'status' => ($nomination['status'] ?? null),
			'rule' => ($nomination['rule'] ?? null),
			'reason' => $reason,
		];
	}//end nominationAuditContext()

	/**
	 * Store a reclassified record; a 500 when it could not be stored.
	 *
	 * @param ArchivalNominationSubject $subject The record and its schema.
	 *
	 * @return JSONResponse|null
	 */
	private function saveReclassified(ArchivalNominationSubject $subject): ?JSONResponse {
		try {
			$this->objectMapper->update($subject->object);
		} catch (Throwable $e) {
			$this->access->logError('[ArchivalController] Could not change the classification of ' . $subject->id . ': ' . $e->getMessage());
			return self::error(error: 'The classification could not be changed', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return null;
	}//end saveReclassified()

	/**
	 * Recompute and store a record's nomination; a 409 when the schema declares no archiving, a 500 on failure.
	 *
	 * @param ArchivalNominationSubject $subject The record and its schema.
	 * @param string                    $reason  Why it is recomputed.
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	private function recomputedNomination(ArchivalNominationSubject $subject, string $reason): array|JSONResponse {
		try {
			$nomination = $this->nominations->recompute(
				request: new NominationRecompute(object: $subject->object, schema: $subject->schema, actor: $this->access->currentUserId(), reason: $reason)
			);

			if (self::isNotApplicable(nomination: $nomination) === true) {
				// The reason names both places a declaration could have lived.
				// "Does not declare an archive block" was true of one of them
				// and sent readers to the schema editor while the answer sat in
				// the schema's `x-openregister-archival` annotation.
				return self::notNominatable(nomination: $nomination);
			}

			$this->objectMapper->update($subject->object);
		} catch (Throwable $e) {
			$this->access->logError('[ArchivalController] Could not recompute the nomination for ' . $subject->id . ': ' . $e->getMessage());
			return self::error(error: 'The nomination could not be recomputed', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		return $nomination;
	}//end recomputedNomination()

	/**
	 * The refusal to nominate a record whose schema declares no archiving, with the reason why.
	 *
	 * @param array $nomination The not-applicable nomination.
	 *
	 * @return JSONResponse A 409 naming the reason.
	 */
	private static function notNominatable(array $nomination): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'This schema declares no archiving, so there is nothing to nominate',
				'reason' => ($nomination['unnominatableReason'] ?? null),
			],
			statusCode: Http::STATUS_CONFLICT
		);
	}//end notNominatable()
}//end class
