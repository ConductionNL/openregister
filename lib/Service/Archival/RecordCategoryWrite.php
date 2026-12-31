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
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\EventRecorderInterface;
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
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class RecordCategoryWrite {
	/**
	 * Constructor.
	 *
	 * @param RecordCategoryStores           $objects     Loads the record and its schema, and stores the record.
	 * @param RecordRetentionStampsInterface $retention   Validates and re-derives the category.
	 * @param EventRecorderInterface         $auditMapper Records the act on the record.
	 */
	public function __construct(
		private readonly RecordCategoryStores $objects,
		private readonly RecordRetentionStampsInterface $retention,
		private readonly EventRecorderInterface $auditMapper,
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
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function set(string $id, string $category, string $reason): RecordCategoryAnswer {
		$record = $this->objects->records->find(id: $id);
		if ($record === null) {
			return $this->refused(status: 404, error: 'Record not found');
		}

		[$object, $schema] = $record;
		$override = new ClassificationOverride();
		$property = $this->categoryProperty(schema: $schema, override: $override);
		if ($property === null) {
			return $this->refused(status: 409, error: 'This schema lets no record set its own category');
		}

		$change = ['property' => $property, 'category' => $category, 'reason' => $reason];
		return $this->recategorise(object: $object, schema: $schema, change: $change, override: $override);
	}//end set()

	/**
	 * Write the new category onto the record, re-derive its stamps and store it.
	 *
	 * @param ObjectEntity                                              $object   The stored record.
	 * @param Schema                                                    $schema   The record's schema.
	 * @param array{property: string, category: string, reason: string} $change   The override property, the new category and why.
	 * @param ClassificationOverride                                    $override Reads the category the record carried before.
	 *
	 * @return RecordCategoryAnswer The accepted write, or the refusal of the new category.
	 *
	 * @throws Throwable When storing the record fails for another reason.
	 */
	private function recategorise(ObjectEntity $object, Schema $schema, array $change, ClassificationOverride $override): RecordCategoryAnswer {
		$previous = $object->getObject();
		$object->setObject(array_merge($previous, [$change['property'] => $change['category']]));
		$stamped = $this->stamp(update: new RecordUpdate(object: $object, schema: $schema, previousData: $previous));
		if ($stamped instanceof RecordCategoryAnswer) {
			return $stamped;
		}

		$change['from'] = $override->requested(property: $change['property'], data: $previous);
		return $this->storeAccepted(object: $stamped, change: $change);
	}//end recategorise()

	/**
	 * Store the re-stamped record, record the act and answer it.
	 *
	 * @param ObjectEntity                                                        $object The re-stamped record.
	 * @param array{property: string, category: string, reason: string, from: mixed} $change The change, with the category before.
	 *
	 * @return RecordCategoryAnswer The accepted write.
	 *
	 * @throws Throwable When storing the record fails.
	 */
	private function storeAccepted(ObjectEntity $object, array $change): RecordCategoryAnswer {
		$this->objects->store->update($object);
		$this->audit(object: $object, context: ['from' => $change['from'], 'to' => $change['category'], 'reason' => $change['reason']]);

		return $this->accepted(object: $object, category: $change['category']);
	}//end storeAccepted()

	/**
	 * Whether the record's schema declares a property through which the record sets its own category.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return boolean True when the record exists and its schema names an override property.
	 *
	 * @spec openspec/changes/archival-classification-one-action/specs/archival-destruction-workflow/spec.md
	 */
	public function allowsOverride(string $id): bool {
		$record = $this->objects->records->find(id: $id);
		if ($record === null) {
			return false;
		}

		return $this->categoryProperty(schema: $record[1], override: new ClassificationOverride()) !== null;
	}//end allowsOverride()

	/**
	 * The data property that holds a record's own category, or null when the schema allows none.
	 *
	 * @param Schema                 $schema   The record's schema.
	 * @param ClassificationOverride $override Reads the override property from the archive settings.
	 *
	 * @return string|null The property name.
	 */
	private function categoryProperty(Schema $schema, ClassificationOverride $override): ?string {
		$archive = $schema->getArchive();
		if (($archive['enabled'] ?? false) !== true) {
			return null;
		}

		return $override->propertyOf(archive: $archive, configuration: ($schema->getConfiguration() ?? []));
	}//end categoryProperty()

	/**
	 * Re-derive the record's retention, or the refusal when the category is invalid or the state forbids it.
	 *
	 * @param RecordUpdate $update The record with its new category and its previous data.
	 *
	 * @return ObjectEntity|RecordCategoryAnswer The stamped record, or a 422/409 refusal.
	 */
	private function stamp(RecordUpdate $update): ObjectEntity|RecordCategoryAnswer {
		try {
			return $this->retention->applyClassification(update: $update);
		} catch (ValidationException $e) {
			return $this->refused(status: 422, error: $e->getMessage());
		} catch (ObjectStateWriteException $e) {
			return $this->refused(status: 409, error: $e->getMessage());
		}
	}//end stamp()

	/**
	 * Record the category change on the record's audit trail.
	 *
	 * @param ObjectEntity         $object  The stored record.
	 * @param array<string, mixed> $context The previous and new category and the reason.
	 *
	 * @return void
	 */
	private function audit(ObjectEntity $object, array $context): void {
		$this->auditMapper->recordObjectEvent(
			event: new ObjectAuditEvent(object: $object, action: 'archival.classification_set', context: $context)
		);
	}//end audit()

	/**
	 * The 200 answer with the record's category and retention.
	 *
	 * @param ObjectEntity $object   The stored record.
	 * @param string       $category The category that was set.
	 *
	 * @return RecordCategoryAnswer The answer.
	 */
	private function accepted(ObjectEntity $object, string $category): RecordCategoryAnswer {
		$retention = ($object->getRetention() ?? []);
		return new RecordCategoryAnswer(
			status: 200,
			data: [
				'classification' => ($retention['classification'] ?? $category),
				'retention' => $retention,
			]
		);
	}//end accepted()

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
