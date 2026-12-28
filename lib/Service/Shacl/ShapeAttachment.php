<?php

/**
 * ShapeAttachment: attach, refresh and remove a schema's shapes slices.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Puts a shapes document on a schema: parses it, cuts the slice for the
 * schema's class, and appends it to `configuration.shacl.shapes` through the
 * schema update path, so the version is bumped and the save rules (caps, body
 * parse) apply. Attaching to a schema whose mode is `off` (or absent) sets it
 * to `enforce`, unless the person attaching chose `warn` (decision 1).
 *
 * Fetching a URL is the caller's: it hands over the fetched body with the
 * source record, so this class stays free of network access and the refresh
 * compares the source document's sha256 without re-slicing an unchanged file.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapeAttachment
{

	/**
	 * The keys a slice's `source` may carry (design 3.1).
	 */
	private const SOURCE_KEYS = ['kind', 'provider', 'reference', 'url', 'version', 'license'];

	/**
	 * Constructor.
	 *
	 * @param ShapesParser          $parser  Reads the document.
	 * @param ShapeSlicer           $slicer  Cuts the slice for the class.
	 * @param SchemaMapperInterface $schemas   The schema update path.
	 * @param SchemaClassIri        $classIris Reads the schema's class IRI.
	 */
	public function __construct(
		private readonly ShapesParser $parser,
		private readonly ShapeSlicer $slicer,
		private readonly SchemaMapperInterface $schemas,
		private readonly SchemaClassIri $classIris=new SchemaClassIri(),
	) {
	}//end __construct()

	/**
	 * Attach a shapes document to a schema.
	 *
	 * @param Schema               $schema   The schema.
	 * @param ShapesDocument       $document The document and where it came from.
	 * @param string|null          $userId   Who attaches it, kept as `source.importedBy`.
	 * @param string|null          $mode     `warn` to attach without enforcing; else `enforce` when the mode was off.
	 *
	 * @return Schema The updated schema.
	 *
	 * @throws ShaclConfigurationException shapes_parse_failed, shapes_no_target, shapes_too_large or shacl_config_invalid.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function attach(Schema $schema, ShapesDocument $document, ?string $userId, ?string $mode=null): Schema {
		$slice = $this->sliceFor(schema: $schema, document: $document, userId: $userId);
		$slice = ['uuid' => Uuid::v4()->toRfc4122()] + $slice;

		$shacl = $this->blockOf(schema: $schema);
		$shacl['shapes'][] = $slice;
		if (($shacl['mode'] ?? 'off') === 'off') {
			$shacl['mode'] = 'enforce';
			if ($mode === 'warn') {
				$shacl['mode'] = 'warn';
			}
		}

		return $this->save(schema: $schema, shacl: $shacl);
	}//end attach()

	/**
	 * Re-slice a slice from a freshly fetched copy of its source document.
	 *
	 * @param Schema         $schema   The schema.
	 * @param string         $uuid     The slice.
	 * @param ShapesDocument $document The fetched source document.
	 * @param string|null    $userId   Who refreshes it.
	 *
	 * @return array{changed: bool, sha256: string, schema: Schema} Whether the document changed, its sha256 and the schema.
	 *
	 * @throws ShaclConfigurationException shape_not_found, or a refusal of the new document.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function refresh(Schema $schema, string $uuid, ShapesDocument $document, ?string $userId): array {
		$shacl = $this->blockOf(schema: $schema);
		$index = $this->indexOf(shacl: $shacl, uuid: $uuid);
		$sha   = hash('sha256', $document->body);
		if (($shacl['shapes'][$index]['sha256'] ?? null) === $sha) {
			return ['changed' => false, 'sha256' => $sha, 'schema' => $schema];
		}

		$shacl['shapes'][$index] = ['uuid' => $uuid] + $this->sliceFor(schema: $schema, document: $document, userId: $userId);

		return ['changed' => true, 'sha256' => $sha, 'schema' => $this->save(schema: $schema, shacl: $shacl)];
	}//end refresh()

	/**
	 * Remove a slice from a schema.
	 *
	 * @param Schema $schema The schema.
	 * @param string $uuid   The slice.
	 *
	 * @return Schema The updated schema.
	 *
	 * @throws ShaclConfigurationException shape_not_found.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function remove(Schema $schema, string $uuid): Schema {
		$shacl = $this->blockOf(schema: $schema);
		$index = $this->indexOf(shacl: $shacl, uuid: $uuid);
		array_splice($shacl['shapes'], $index, 1);

		return $this->save(schema: $schema, shacl: $shacl);
	}//end remove()

	/**
	 * The slice entry for a document, without its uuid.
	 *
	 * @param Schema         $schema   The schema.
	 * @param ShapesDocument $document The document.
	 * @param string|null    $userId   Who attaches it.
	 *
	 * @return array<string, mixed> The slice entry.
	 */
	private function sliceFor(Schema $schema, ShapesDocument $document, ?string $userId): array {
		$classIri = $this->classIris->of(schema: $schema);
		if ($classIri === null) {
			throw new ShaclConfigurationException(
				errorCode: 'shapes_no_target',
				message: 'The schema has no class IRI to match shapes against; set configuration.x-rdf-class.',
				detail: ['classIri' => null, 'targetsFound' => []]
			);
		}

		$graph  = $this->parser->parse(body: $document->body, format: $document->format, url: ($document->source['url'] ?? null));
		$sliced = $this->slicer->slice(shapes: $graph, classIri: $classIri);

		$source = array_intersect_key($document->source, array_flip(self::SOURCE_KEYS));
		$source['fetchedAt']  = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$source['importedBy'] = $userId;

		return [
			'title' => self::titleOf(classIri: $classIri),
			'format' => 'turtle',
			'body' => $sliced['body'],
			'sha256' => hash('sha256', $document->body),
			'shapeCount' => $sliced['shapeCount'],
			'targetIris' => $sliced['targetIris'],
			'source' => $source,
		];
	}//end sliceFor()

	/**
	 * A slice's title: the class IRI's last segment, with its first letter capitalised.
	 *
	 * @param string $classIri The class IRI.
	 *
	 * @return string The title, `Nummeraanduiding` for `.../bag/nummeraanduiding`.
	 */
	private static function titleOf(string $classIri): string {
		$tail = (string) preg_replace('/^.*[\/#]/', '', rtrim($classIri, '/#'));

		return ucfirst(rawurldecode($tail));
	}//end titleOf()

	/**
	 * The schema's shacl block, with a shapes list.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function blockOf(Schema $schema): array {
		$shacl = (($schema->getConfiguration() ?? [])['shacl'] ?? []);
		if (is_array($shacl) === false) {
			$shacl = [];
		}

		if (is_array($shacl['shapes'] ?? null) === false) {
			$shacl['shapes'] = [];
		}

		return $shacl;
	}//end blockOf()

	/**
	 * Where a slice sits in the block.
	 *
	 * @param array<string, mixed> $shacl The block.
	 * @param string               $uuid  The slice.
	 *
	 * @return int The index.
	 *
	 * @throws ShaclConfigurationException shape_not_found.
	 */
	private function indexOf(array $shacl, string $uuid): int {
		foreach ($shacl['shapes'] as $index => $slice) {
			if (is_array($slice) === true && ($slice['uuid'] ?? null) === $uuid) {
				return (int) $index;
			}
		}

		throw new ShaclConfigurationException(
			errorCode: 'shape_not_found',
			message: 'The schema has no shapes slice '.$uuid.'.',
			detail: ['shape' => $uuid]
		);
	}//end indexOf()

	/**
	 * Store the block through the schema update path.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $shacl  The new block.
	 *
	 * @return Schema The updated schema.
	 */
	private function save(Schema $schema, array $shacl): Schema {
		$configuration = ($schema->getConfiguration() ?? []);
		$configuration['shacl'] = $shacl;

		return $this->schemas->updateFromArray(id: (int) $schema->getId(), object: ['configuration' => $configuration]);
	}//end save()
}//end class
