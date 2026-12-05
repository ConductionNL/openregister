<?php

/**
 * ClassificationFloorCheck: the classification floor as a check a validate-only call can run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\ObjectSaveCheck;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use Throwable;

/**
 * Answers, before a write, whether a save would be refused for a label below the floor.
 *
 * Runs the same {@see ClassificationFloorGuard} a save runs, so a validate
 * call and the save cannot disagree. A caller that has to do work before the
 * record is written (store a file, say) asks `validateObject()` first.
 *
 * @spec openspec/changes/classification-clearance-on-an-object/specs/classification-clearance/spec.md#requirement-a-write-may-raise-a-classification-and-not-lower-it-below-its-floor
 */
final class ClassificationFloorCheck implements ObjectSaveCheck {

	/**
	 * The rule name a below-floor refusal carries.
	 *
	 * @var string
	 */
	public const RULE = 'classification-floor';

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface $mapper Reads the object a floor's reference names.
	 */
	public function __construct(
		private readonly MagicMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * The below-floor refusal of an object as it would be saved, if any.
	 *
	 * @param array<string, mixed> $object   The object data as it would be saved.
	 * @param Schema               $schema   Its schema.
	 * @param ObjectEntity|null    $existing The stored object on an update.
	 *
	 * @return array<int, array{property: string, message: string, rule: string}>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The floor reads the object as it will be written.
	 *
	 * @spec openspec/changes/classification-clearance-on-an-object/specs/classification-clearance/spec.md#requirement-a-write-may-raise-a-classification-and-not-lower-it-below-its-floor
	 */
	public function check(array $object, Schema $schema, ?ObjectEntity $existing): array {
		$guard = new ClassificationFloorGuard(
			referencedData: function (string $reference): ?array {
				try {
					return $this->mapper->find(identifier: $reference, _rbac: false, _multitenancy: false)->getObject();
				} catch (Throwable) {
					return null;
				}
			}
		);

		try {
			$guard->refuseBelowFloor(schema: $schema, data: $object);
		} catch (ValidationException $refused) {
			return [['property' => $this->labelProperty(schema: $schema), 'message' => $refused->getMessage(), 'rule' => self::RULE]];
		}

		return [];
	}//end check()

	/**
	 * The property that carries the label, named by the schema's block.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string The property name.
	 */
	private function labelProperty(Schema $schema): string {
		$block = (new SchemaAnnotation(schema: $schema, key: ClassificationScale::ANNOTATION))->value();

		return ClassificationScale::fromBlock(block: (array)$block)->property();
	}//end labelProperty()
}//end class
