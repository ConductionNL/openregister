<?php

/**
 * ClassificationFloorCheck: the classification floor as a validate-only rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use Throwable;

/**
 * Answers, without saving, whether a sample's classification label ranks below its declared floor.
 *
 * The save refuses such a label through the same ClassificationFloorGuard, so a
 * validate-only call and the save cannot disagree. An app that writes a file
 * before the record (a document upload) asks this first, through
 * `validateObject()`, so a refused label leaves nothing behind.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-write-may-raise-a-classification-and-not-lower-it-below-its-floor
 */
class ClassificationFloorCheck implements ObjectSaveCheck {

	/**
	 * The rule name in a validation verdict.
	 *
	 * @var string
	 */
	public const RULE = 'classification-floor';

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface $objects Reads the object a floor's reference names.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MagicMapperInterface $objects,
	) {
	}//end __construct()

	/**
	 * The refusal of a label below the sample's floor, or none.
	 *
	 * @param array<string, mixed> $object   The object data as it would be saved.
	 * @param Schema               $schema   Its schema.
	 * @param ObjectEntity|null    $existing The stored object on an update (unused: the floor reads the data as saved).
	 *
	 * @return array<int, array{property: string, message: string, rule: string}>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $existing is part of the ObjectSaveCheck contract.
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-write-may-raise-a-classification-and-not-lower-it-below-its-floor
	 */
	#[\Override]
	public function check(array $object, Schema $schema, ?ObjectEntity $existing): array {
		$guard = new ClassificationFloorGuard(referencedData: $this->referencedData(...));

		try {
			$guard->refuseBelowFloor(schema: $schema, data: $object);
		} catch (ValidationException $refused) {
			return [['property' => $this->propertyOf(schema: $schema), 'message' => $refused->getMessage(), 'rule' => self::RULE]];
		}

		return [];
	}//end check()

	/**
	 * The data of a referenced object, read without access rules, or null when it cannot be read.
	 *
	 * @param string $reference The reference to the object.
	 *
	 * @return array<string, mixed>|null The object's data.
	 */
	private function referencedData(string $reference): ?array {
		try {
			return $this->objects->find(identifier: $reference, _rbac: false, _multitenancy: false)->getObject();
		} catch (Throwable) {
			return null;
		}
	}//end referencedData()

	/**
	 * The property the schema's classification block reads its label from.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string
	 */
	private function propertyOf(Schema $schema): string {
		$block = (new SchemaAnnotation(schema: $schema, key: ClassificationScale::ANNOTATION))->value();
		if (is_array($block) === false) {
			return '';
		}

		return ClassificationScale::fromBlock(block: $block)->property();
	}//end propertyOf()
}//end class
