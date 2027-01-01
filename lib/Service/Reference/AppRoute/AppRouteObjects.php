<?php

/**
 * OpenRegister App Route Objects
 *
 * Turns a link into an app route into the register, schema and object it names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * Resolves a link below the web root to `{registerId, schemaId, uuid}` through the app route index.
 *
 * Slugs are resolved to ids here, at lookup time, so the cached index never holds a database id (design D3).
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRouteObjects {

	/**
	 * Constructor.
	 *
	 * @param AppRouteIndexes         $indexes   The route index of each app.
	 * @param RegisterMapperInterface $registers Resolves register slugs.
	 * @param SchemaMapperInterface   $schemas   Resolves schema slugs.
	 */
	public function __construct(
		private readonly AppRouteIndexes $indexes,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The object a link names, or null when it names no object of a known register and schema.
	 *
	 * @param string $path The link below the web root, such as `/apps/dossiq/cases/<uuid>`.
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function resolve(string $path): ?array {
		$match = $this->indexes->forPath(path: $path)?->match(path: $path);
		if (self::namesObject(match: $match) === false) {
			return null;
		}

		return $this->firstHolding(match: $match);
	}//end resolve()

	/**
	 * Whether a match names an object: an object route with an identifier, a register slug and a schema slug.
	 *
	 * @param AppRouteMatch|null $match The match, or null when the link matched nothing.
	 *
	 * @return bool
	 */
	private static function namesObject(?AppRouteMatch $match): bool {
		if ($match === null || $match->isObject() === false || in_array($match->identifier, [null, ''], true) === true) {
			return false;
		}

		return $match->registerSlug !== null && $match->schemaSlug !== null;
	}//end namesObject()

	/**
	 * The first schema candidate whose register the slugs name, with that register.
	 *
	 * With one register and one schema candidate the pair is taken as declared, without a read.
	 *
	 * @param AppRouteMatch $match A match that names an object.
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null
	 */
	private function firstHolding(AppRouteMatch $match): ?array {
		$registerIds = self::idsOf(found: $this->registers->findIdsBySlugs([(string)$match->registerSlug]), slug: (string)$match->registerSlug);
		$schemaIds   = self::idsOf(found: $this->schemas->findIdsBySlugs([(string)$match->schemaSlug]), slug: (string)$match->schemaSlug);
		if (count($schemaIds) === 1 && count($registerIds) === 1) {
			return ['registerId' => $registerIds[0], 'schemaId' => $schemaIds[0], 'uuid' => (string)$match->identifier];
		}

		foreach ($schemaIds as $schemaId) {
			$registerId = $this->registerHolding(schemaId: $schemaId, registerIds: $registerIds);
			if ($registerId !== null) {
				return ['registerId' => $registerId, 'schemaId' => $schemaId, 'uuid' => (string)$match->identifier];
			}
		}

		return null;
	}//end firstHolding()

	/**
	 * The register among the candidates that holds the schema, or null.
	 *
	 * @param int        $schemaId    The schema.
	 * @param array<int> $registerIds The registers the slug names.
	 *
	 * @return int|null
	 */
	private function registerHolding(int $schemaId, array $registerIds): ?int {
		if ($registerIds === []) {
			return null;
		}

		$holding = array_map('intval', $this->registers->getAllRegisterIdsWithSchema($schemaId));
		foreach ($registerIds as $registerId) {
			if (in_array($registerId, $holding, true) === true) {
				return $registerId;
			}
		}

		return null;
	}//end registerHolding()

	/**
	 * The ids a slug lookup found for one slug.
	 *
	 * @param array<string, array<int, int|string>> $found Lower-cased slug => ids.
	 * @param string                                $slug  The slug.
	 *
	 * @return array<int>
	 */
	private static function idsOf(array $found, string $slug): array {
		return array_values(array_map('intval', $found[strtolower($slug)] ?? []));
	}//end idsOf()
}//end class
