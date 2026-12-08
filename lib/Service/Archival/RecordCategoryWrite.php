<?php

/**
 * OpenRegister archival domain: write one record's selectielijst category override.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git_id>
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\RecordUpdate;
use Throwable;

/**
 * Writes the per-record category override a schema declares.
 *
 * The override is not new: a schema names an object property through which one
 * record overrides its category (`archive.classificationProperty` or
 * `categoryProperty`), and every save validates and re-derives it through
 * `RecordRetentionStampsInterface::applyClassification()`. This writes that same
 * property through that same method, so the rules cannot drift: an unknown
 * category is refused and a record already nominated keeps its category. The
 * act is recorded on the record as `archival.classification_set`.
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */
class RecordCategoryWrite {
	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface           $objectMapper Loads and stores the record.
	 * @param SchemaMapperInterface          $schemaMapper Loads the record's schema.
	 * @param RecordRetentionStampsInterface $retention    Validates and re-derives the category.
	 * @param AuditTrailMapperInterface      $auditMapper  Records the act on the record.
	 */
	public function __construct(
		private readonly MagicMapperInterface $objectMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly RecordRetentionStampsInterface $retention,
		private readonly AuditTrailMapperInterface $auditMapper,
	) {
	}//end __construct()

	/**
	 * Set one record's category, or say why not.
	 *
	 * @param string $id       The record uuid.
	 * @param string $category The selectielijst category to set.
	 * @param string $reason   Why, recorded with the act.
	 *
	 * @return RecordCategoryAnswer 200 with the category and retention; 404, 409 or 422 with an error.
	 *
	 * @throws Throwable When storing the record fails for another reason.
	 *
	 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
	 */
	public function set(string $id, string $category, string $reason): RecordCategoryAnswer {
		try {
			$object = $this->objectMapper->find($id, null, null, false, false, false);
			$schema = $this->schemaMapper->find(id: (string)$object->getSchema());
		} catch (Throwable) {
			return $this->refused(status: 404, error: 'Record not found');
		}

		$archive  = ($schema->getArchive() ?? []);
		$override = new ClassificationOverride();
		$property = $override->propertyOf(archive: $archive, configuration: ($schema->getConfiguration() ?? []));
		if (($archive['enabled'] ?? false) !== true || $property === null) {
			return $this->refused(status: 409, error: 'This schema lets no record set its own category');
		}

		$previous = ($object->getObject() ?? []);
		$object->setObject(array_merge($previous, [$property => $category]));

		try {
			$object = $this->retention->applyClassification(update: new RecordUpdate(object: $object, schema: $schema, previousData: $previous));
		} catch (ValidationException $e) {
			return $this->refused(status: 422, error: $e->getMessage());
		} catch (ObjectStateWriteException $e) {
			return $this->refused(status: 409, error: $e->getMessage());
		}

		$this->objectMapper->update($object);
		$this->auditMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $object,
				action: 'archival.classification_set',
				context: [
					'from' => $override->requested(property: $property, data: $previous),
					'to' => $category,
					'reason' => $reason,
				]
			)
		);

		$retention = ($object->getRetention() ?? []);
		return new RecordCategoryAnswer(
			status: 200,
			data: [
				'classification' => ($retention['classification'] ?? $category),
				'retention' => $retention,
			]
		);
	}//end set()

	/**
	 * A refusal with its reason.
	 *
	 * @param integer $status The HTTP status.
	 * @param string  $error  Why the write was refused.
	 *
	 * @return RecordCategoryAnswer The answer.
	 */
	private function refused(int $status, string $error): RecordCategoryAnswer {
		return new RecordCategoryAnswer(status: $status, data: ['error' => $error]);
	}//end refused()
}//end class
