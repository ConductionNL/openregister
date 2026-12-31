<?php

/**
 * OpenRegister PropertyWriteOnlyRules
 *
 * The write-only half of property-level RBAC: stripping declared write-only locations from outgoing
 * data, finding the ones an update omits, and carrying the stored values forward.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker;
use Psr\Log\LoggerInterface;

/**
 * Write-only property rules over one schema and one body.
 *
 * A top-level `writeOnly: true` property is a single-segment dot-path, so both declaration surfaces
 * collapse into one rule. Only an ABSENT location counts as omitted: an explicit null clears the secret.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
 */
final class PropertyWriteOnlyRules {

	/**
	 * Bundle the walker and the logger.
	 *
	 * @param WriteOnlyPathWalker $paths  Walks one declared dot-path through a body.
	 * @param LoggerInterface     $logger Logger for a stripped top-level property.
	 */
	public function __construct(
		private readonly WriteOnlyPathWalker $paths,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Remove every write-only location from outgoing object data, for every reader.
	 *
	 * @param Schema $schema Schema whose write-only declarations apply.
	 * @param array  $object Object data to filter.
	 *
	 * @return array<string, mixed> Object data with write-only properties removed.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	public function strip(Schema $schema, array $object): array {
		$hasProperties = $schema->hasWriteOnlyProperties();
		$paths         = $schema->getWriteOnlyPaths();

		if ($hasProperties === false && empty($paths) === true) {
			return $object;
		}

		if ($hasProperties === true) {
			$object = $this->stripTopLevel(schema: $schema, object: $object);
		}

		foreach ($paths as $path) {
			$object = $this->paths->strip(path: $path, object: $object);
		}

		return $this->paths->withoutFlatPathsUnder(object: $object, roots: array_merge($schema->getWriteOnlyProperties(), $paths));
	}//end strip()

	/**
	 * The declared write-only locations an incoming update payload omits.
	 *
	 * @param Schema $schema   Schema whose write-only declarations apply.
	 * @param array  $incoming The raw incoming update payload.
	 *
	 * @return array<int, string> Declared dot-paths absent from the payload (possibly empty).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	public function omittedPaths(Schema $schema, array $incoming): array {
		$declared = array_merge($schema->getWriteOnlyProperties(), $schema->getWriteOnlyPaths());

		$omitted = [];
		foreach ($declared as $path) {
			if ($this->paths->exists(path: $path, object: $incoming) === false) {
				$omitted[] = $path;
			}
		}

		return $omitted;
	}//end omittedPaths()

	/**
	 * Carry stored write-only values forward onto a payload that omitted them.
	 *
	 * @param array            $prepared The prepared update payload.
	 * @param OmittedWriteOnly $omitted  The raw stored object and the declared paths absent from the payload.
	 *
	 * @return array The payload with the omitted values carried forward.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	public function restore(array $prepared, OmittedWriteOnly $omitted): array {
		return $this->paths->restoreOmitted(prepared: $prepared, omitted: $omitted);
	}//end restore()

	/**
	 * Remove the top-level `writeOnly: true` properties from outgoing object data.
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array  $object Object data to filter
	 *
	 * @return array Object data without its write-only properties
	 */
	private function stripTopLevel(Schema $schema, array $object): array {
		foreach ($schema->getWriteOnlyProperties() as $propertyName) {
			if (array_key_exists($propertyName, $object) === true) {
				unset($object[$propertyName]);
				$this->logger->debug(
					message: '[PropertyRbacHandler] Stripped write-only property',
					context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $propertyName]
				);
			}
		}

		return $object;
	}//end stripTopLevel()

}//end class
