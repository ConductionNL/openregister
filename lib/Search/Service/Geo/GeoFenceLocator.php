<?php

/**
 * OpenRegister geo-fence locator: the geo-fences of an object's schema that contain it
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Geo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Geo;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads the geo-fences of an object's schema and returns those that fire an
 * event type and contain the object's location.
 *
 * A schema that cannot be read, or whose stored declaration is invalid, has
 * no geo-fences here: an object write must not fail on them. Both cases are
 * logged.
 *
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
 */
class GeoFenceLocator {
	/**
	 * Reads a schema's geo-fences.
	 *
	 * @var GeoFenceDeclaration
	 */
	private readonly GeoFenceDeclaration $declaration;

	/**
	 * Finds the geo-fences a location falls in.
	 *
	 * @var GeoFenceMatcher
	 */
	private readonly GeoFenceMatcher $matcher;

	/**
	 * Build the locator.
	 *
	 * @param SchemaMapperInterface $schemaMapper Finds the object's schema.
	 * @param LoggerInterface $logger Logs a schema that cannot be read or declares invalid geo-fences.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger,
	) {
		$evaluator = new GeoSpatialEvaluator();
		$this->declaration = new GeoFenceDeclaration();
		$this->matcher = new GeoFenceMatcher(evaluator: $evaluator, applier: new GeoFilterApplier(evaluator: $evaluator));
	}//end __construct()

	/**
	 * The geo-fences of the object's schema that fire the event type and contain the object.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string $eventType The event type, for example create.
	 *
	 * @return list<GeoFence> In declaration order.
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-multiple-overlapping-geo-fences
	 */
	public function fencesContaining(ObjectEntity $object, string $eventType): array {
		$fences = $this->matcher->firing(fences: $this->declaredFences(object: $object), eventType: $eventType);

		return $this->matcher->matching(objectData: $object->getObject(), fences: $fences);
	}//end fencesContaining()

	/**
	 * The geo-fences the object's schema declares; none when it declares none or an invalid set.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return list<GeoFence>
	 */
	private function declaredFences(ObjectEntity $object): array {
		$configuration = $this->schemaConfiguration(object: $object);
		if (isset($configuration[GeoFenceDeclaration::CONFIG_KEY]) === false) {
			return [];
		}

		try {
			return $this->declaration->fromConfiguration($configuration);
		} catch (InvalidArgumentException $e) {
			$this->logger->warning(
				'OpenRegister: schema {schema} has an invalid geo-fence declaration: {message}',
				['schema' => (string)$object->getSchema(), 'message' => $e->getMessage()]
			);
			return [];
		}
	}//end declaredFences()

	/**
	 * The configuration of the object's schema, or null when it has none or cannot be read.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schemaConfiguration(ObjectEntity $object): ?array {
		$schemaRef = (string)$object->getSchema();
		if ($schemaRef === '') {
			return null;
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->schemaMapper->find($schemaRef, _rbac: false)->getConfiguration();
		} catch (\Throwable $e) {
			$this->logger->debug(
				'OpenRegister: geo-fences skipped, schema {schema} could not be read: {message}',
				['schema' => $schemaRef, 'message' => $e->getMessage()]
			);
			return null;
		}
	}//end schemaConfiguration()
}//end class
