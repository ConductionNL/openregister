<?php

/**
 * OpenRegister related document IRIs
 *
 * Resolves the UUIDs a page of objects names in its relation properties to
 * the related objects' document IRIs, in one batch, so the serializer can
 * render each relation as the related thing, `{related doc}#this`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

use OCA\OpenRegister\Db\ObjectIndexLocator;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\IURLGenerator;
use Throwable;

/**
 * Batch lookup from related-object UUID to its document IRI.
 *
 * A UUID the object index does not place, or whose register or schema the
 * caller may not read, is left out: the serializer keeps such a value as it is.
 *
 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
 */
class RelatedDocumentIris {

	/**
	 * Route slugs of the registers and schemas resolved so far, keyed `r{id}` / `s{id}`; null when unreadable.
	 *
	 * @var array<string, string|null>
	 */
	private array $slugs = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectIndexLocator      $index     The read side of the uuid-to-table index.
	 * @param RegisterMapperInterface $registers The registers (for the route slug).
	 * @param SchemaMapperInterface   $schemas   The schemas (for the route slug).
	 * @param IURLGenerator           $urls      The URL generator (for the show route).
	 */
	public function __construct(
		private readonly ObjectIndexLocator $index,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The document IRI of every UUID that names a live object.
	 *
	 * @param array<int, string> $uuids The related-object UUIDs.
	 *
	 * @return array<string, string> Document IRI by UUID.
	 *
	 * @spec openspec/changes/rdf-serialisation/specs/json-ld-output/spec.md#requirement-id-must-be-the-objects-thing-iri-distinct-from-its-document-iri
	 */
	public function of(array $uuids): array {
		if ($uuids === [] || $this->index->isReadable() === false) {
			return [];
		}

		$iris = [];
		foreach ($this->index->locateUuids(uuids: $uuids, includeDeleted: false, registerIdScope: null) as $table => $found) {
			$iris += $this->irisIn(table: (string)$table, uuids: $found);
		}

		return $iris;
	}//end of()

	/**
	 * The document IRIs of the UUIDs one magic table holds; none when its register or schema cannot be read.
	 *
	 * @param string             $table The unprefixed magic table name.
	 * @param array<int, string> $uuids The UUIDs the index placed in it.
	 *
	 * @return array<string, string> Document IRI by UUID.
	 */
	private function irisIn(string $table, array $uuids): array {
		$place = $this->routePlace(table: $table);
		if ($place === null) {
			return [];
		}

		$iris = [];
		foreach ($uuids as $uuid) {
			$iris[$uuid] = $this->urls->linkToRouteAbsolute(
				'openregister.objects.show',
				['register' => $place[0], 'schema' => $place[1], 'id' => $uuid]
			);
		}

		return $iris;
	}//end irisIn()

	/**
	 * The register and schema route slugs of a magic table, or null when either cannot be read.
	 *
	 * @param string $table The unprefixed magic table name.
	 *
	 * @return array{0: string, 1: string}|null The register slug and the schema slug.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectIndexMapper::tableIds parses a name; there is nothing to inject.
	 */
	private function routePlace(string $table): ?array {
		$ids = ObjectIndexMapper::tableIds(tableName: $table);
		if ($ids === null) {
			return null;
		}

		$register = $this->slug(key: 'r' . $ids[0], load: fn (): Register => $this->registers->find($ids[0]));
		$schema   = $this->slug(key: 's' . $ids[1], load: fn (): Schema => $this->schemas->find($ids[1]));
		if ($register === null || $schema === null) {
			return null;
		}

		return [$register, $schema];
	}//end routePlace()

	/**
	 * The route slug of a register or schema, loaded once under the caller's rights.
	 *
	 * @param string   $key  The cache key.
	 * @param callable $load Loads the entity; throws when it is missing or unreadable.
	 *
	 * @return string|null The slug, or null when it could not be loaded.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRouteSlug is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function slug(string $key, callable $load): ?string {
		if (array_key_exists($key, $this->slugs) === false) {
			try {
				$this->slugs[$key] = JsonLdRouteSlug::of(entity: $load());
			} catch (Throwable) {
				$this->slugs[$key] = null;
			}
		}

		return $this->slugs[$key];
	}//end slug()
}//end class
