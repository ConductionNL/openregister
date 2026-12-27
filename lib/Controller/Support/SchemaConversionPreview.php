<?php

/**
 * OpenRegister schema property conversion preview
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The answers of the property conversion endpoints: which conversions exist, and
 * what converting one property of a schema would do to its stored values.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaConversionPreview {
	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationDomain $domain       The conversion service and the stored-value reader.
	 * @param SchemaMapperInterface $schemaMapper Finds the schema whose property is converted.
	 * @param IRequest              $request      Carries the property and the target type.
	 */
	public function __construct(
		private readonly SchemaMigrationDomain $domain,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The supported conversions, none when conversion is not configured.
	 *
	 * @return JSONResponse The conversions and their count.
	 */
	public function supported(): JSONResponse {
		$supported = ($this->domain->conversions?->supported() ?? []);

		return new JSONResponse(['results' => $supported, 'total' => count($supported)]);
	}//end supported()

	/**
	 * What converting the requested property of a schema would do.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The preview, or the refusal with its status.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-a-property-type-change-on-populated-objects-is-a-declared-conversion-req-clh-005
	 */
	public function preview(int $id): JSONResponse {
		$conversions = $this->domain->conversions;
		if ($conversions === null || $this->domain->objectReader->canReadValues() === false) {
			return new JSONResponse(['error' => 'Property conversion is not configured'], 501);
		}

		$schema = $this->schemaOrRefusal(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		$change = $this->requestedConversion(schema: $schema, schemaId: $id);
		if ($change instanceof JSONResponse) {
			return $change;
		}

		return $this->conversionPreview(conversions: $conversions, change: $change);
	}//end preview()

	/**
	 * The schema with this id, or the 404 refusal.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|JSONResponse The schema, or a 404 refusal.
	 */
	private function schemaOrRefusal(int $id): Schema|JSONResponse {
		try {
			return $this->schemaMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Schema not found'], 404);
		}
	}//end schemaOrRefusal()

	/**
	 * The conversion the request asks for, or the refusal.
	 *
	 * @param Schema $schema   The schema.
	 * @param int    $schemaId The schema id.
	 *
	 * @return PropertyConversionChange|JSONResponse The change, or a 422/404 refusal.
	 */
	private function requestedConversion(Schema $schema, int $schemaId): PropertyConversionChange|JSONResponse {
		$property = trim((string)$this->request->getParam('property', ''));
		$target   = trim((string)$this->request->getParam('to', ''));
		if ($property === '' || $target === '') {
			return new JSONResponse(['error' => 'Both "property" and "to" are required'], 422);
		}

		$definition = ($schema->getProperties()[$property] ?? null);
		if (is_array($definition) === false) {
			return new JSONResponse(['error' => sprintf('The schema has no property "%s"', $property)], 404);
		}

		$from = trim((string)($definition['type'] ?? 'string'));

		return new PropertyConversionChange(schemaId: $schemaId, property: $property, from: $from, to: $target);
	}//end requestedConversion()

	/**
	 * The preview of a supported conversion, or the refusal of an unsupported one.
	 *
	 * @param PropertyConversionServiceInterface $conversions The conversion service.
	 * @param PropertyConversionChange           $change      The requested change.
	 *
	 * @return JSONResponse The preview, or a 422 naming why the conversion is refused.
	 */
	private function conversionPreview(PropertyConversionServiceInterface $conversions, PropertyConversionChange $change): JSONResponse {
		if ($conversions->isSupported(from: $change->from, to: $change->to) === false) {
			return new JSONResponse(
				array_merge(['error' => $conversions->refusalReason(from: $change->from, to: $change->to)], $change->toArray(), ['supported' => false]),
				422
			);
		}

		$values  = $this->domain->objectReader->storedValues(schemaId: $change->schemaId, property: $change->property);
		$preview = $conversions->preview(values: $values, from: $change->from, to: $change->to);

		return new JSONResponse(array_replace($preview, $change->toArray()));
	}//end conversionPreview()
}//end class
