<?php

/**
 * OpenRegister archival domain: an archivist sets one record's selectielijst category.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git_id>
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\Archival\ClassificationOverride;
use OCA\OpenRegister\Service\RecordUpdate;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the per-record category override a schema declares, as an archivist.
 *
 * The override itself is not new: a schema names an object property through
 * which one record overrides its category (`archive.classificationProperty`
 * or `categoryProperty`), and every save validates and re-derives it through
 * `RecordRetentionStampsInterface::applyClassification()`. What was missing is
 * a way for a records manager to set it without write rights on the register,
 * and with the act recorded. This writes that same property through that same
 * method, so the rules cannot drift: an unknown category is refused, and a
 * record already nominated at its terminal state keeps its category.
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */
class ArchivalClassificationController extends Controller {
	/**
	 * The group whose members may set a category, besides administrators.
	 *
	 * @var string
	 */
	private const ARCHIVIST_GROUP = 'archivaris';

	/**
	 * Constructor.
	 *
	 * @param IRequest                       $request      The request.
	 * @param MagicMapperInterface           $objectMapper Loads and stores the record.
	 * @param SchemaMapperInterface          $schemaMapper Loads the record's schema.
	 * @param RecordRetentionStampsInterface $retention    Validates and re-derives the category.
	 * @param AuditTrailMapperInterface      $auditMapper  Records the act on the record.
	 * @param IUserSession                   $userSession  The caller.
	 * @param IGroupManager                  $groupManager The caller's groups.
	 * @param LoggerInterface                $logger       Logs a failed write.
	 */
	public function __construct(
		IRequest $request,
		private readonly MagicMapperInterface $objectMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly RecordRetentionStampsInterface $retention,
		private readonly AuditTrailMapperInterface $auditMapper,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Set one record's selectielijst category.
	 *
	 * PUT /api/archival/objects/{id}/classification with `classification` and
	 * `reason`. 400 without either, 403 for a caller who is neither archivist
	 * nor administrator, 404 for an unknown record, 409 when the schema allows
	 * no per-record category or the record is already nominated, 422 for a
	 * category no selectielijst row answers.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return JSONResponse The record's category and retention block after the write.
	 *
	 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		$refusal = $this->requireArchivist();
		if ($refusal !== null) {
			return $refusal;
		}

		$category = trim((string)$this->request->getParam('classification', ''));
		$reason   = trim((string)$this->request->getParam('reason', ''));
		if ($category === '' || $reason === '') {
			return $this->answer(error: 'Setting a category is recorded, so a classification and a reason are required', status: Http::STATUS_BAD_REQUEST);
		}

		try {
			$object = $this->objectMapper->find($id, null, null, false, false, false);
			$schema = $this->schemaMapper->find(id: (string)$object->getSchema());
		} catch (Throwable) {
			return $this->answer(error: 'Record not found', status: Http::STATUS_NOT_FOUND);
		}

		$archive  = ($schema->getArchive() ?? []);
		$property = (new ClassificationOverride())->propertyOf(archive: $archive, configuration: ($schema->getConfiguration() ?? []));
		if (($archive['enabled'] ?? false) !== true || $property === null) {
			return $this->answer(error: 'This schema lets no record set its own category', status: Http::STATUS_CONFLICT);
		}

		$previous = ($object->getObject() ?? []);
		$object->setObject(array_merge($previous, [$property => $category]));

		try {
			$object = $this->retention->applyClassification(update: new RecordUpdate(object: $object, schema: $schema, previousData: $previous));
			$this->objectMapper->update($object);
		} catch (ValidationException $e) {
			return $this->answer(error: $e->getMessage(), status: Http::STATUS_UNPROCESSABLE_ENTITY);
		} catch (ObjectStateWriteException $e) {
			return $this->answer(error: $e->getMessage(), status: Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			$this->logger->error('[ArchivalClassificationController] Could not set the category of ' . $id . ': ' . $e->getMessage());
			return $this->answer(error: 'The category could not be set', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$this->auditMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $object,
				action: 'archival.classification_set',
				context: [
					'from' => (new ClassificationOverride())->requested(property: $property, data: $previous),
					'to' => $category,
					'reason' => $reason,
				]
			)
		);

		$retention = ($object->getRetention() ?? []);
		return new JSONResponse(
			data: [
				'classification' => ($retention['classification'] ?? $category),
				'retention' => $retention,
			],
			statusCode: Http::STATUS_OK
		);
	}//end update()

	/**
	 * Refuse a caller who is neither an archivist nor an administrator.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller may set a category.
	 */
	private function requireArchivist(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->answer(error: 'Niet geauthenticeerd', status: Http::STATUS_UNAUTHORIZED);
		}

		$uid = $user->getUID();
		if ($this->groupManager->isInGroup($uid, self::ARCHIVIST_GROUP) === false && $this->groupManager->isAdmin($uid) === false) {
			return $this->answer(error: 'Onvoldoende rechten: archivaris rol is vereist', status: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end requireArchivist()

	/**
	 * An error answer.
	 *
	 * @param string  $error  What went wrong.
	 * @param integer $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private function answer(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: $status);
	}//end answer()
}//end class
