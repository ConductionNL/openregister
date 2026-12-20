<?php

/**
 * OpenRegister entity reference match
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * The id a schema or register reference names: by direct id (numeric or UUID) first, then by slug.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class EntityReferenceMatch {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs a failing slug lookup.
	 */
	public function __construct(private readonly LoggerInterface $logger) {
	}//end __construct()

	/**
	 * The id a reference names: by direct id first, then by slug.
	 *
	 * @param string       $reference The reference without query parameters.
	 * @param EntityLookup $lookup    How to find the entity by id and list the candidates.
	 *
	 * @return null|numeric-string
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function idOf(string $reference, EntityLookup $lookup): ?string {
		return $this->directIdMatch(reference: $reference, find: $lookup->find)
			?? $this->slugLookup(reference: $reference, lookup: $lookup);
	}//end idOf()

	/**
	 * The id of the entity a direct-id reference (a numeric id or a UUID) names, or null when it is no direct id
	 * or names nothing.
	 *
	 * @param string   $reference The reference without query parameters.
	 * @param callable $find      Finds the entity by id; throws DoesNotExistException when there is none.
	 *
	 * @return string|null
	 */
	private function directIdMatch(string $reference, callable $find): ?string {
		if (is_numeric($reference) === false
			&& preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $reference) !== 1
		) {
			return null;
		}

		try {
			return (string)$find($reference)->getId();
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end directIdMatch()

	/**
	 * The id of the entity whose slug is the reference's last path segment (the whole reference without a `/`).
	 *
	 * A failing lookup is logged and yields null.
	 *
	 * @param string       $reference The reference without query parameters.
	 * @param EntityLookup $lookup    Lists the candidate entities, and names what is looked up for the log line.
	 *
	 * @return null|numeric-string
	 */
	private function slugLookup(string $reference, EntityLookup $lookup): ?string {
		try {
			return $this->slugMatch(entities: ($lookup->findAll)(), slug: array_slice(explode('/', $reference), -1)[0]);
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[RelationCascadeHandler] Error finding ' . $lookup->kind . ' by slug: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return null;
	}//end slugLookup()

	/**
	 * The id of the first entity whose slug equals the given slug, ignoring case.
	 *
	 * @param iterable<Schema|Register> $entities The schemas or registers.
	 * @param string                    $slug     The slug to match.
	 *
	 * @return null|numeric-string
	 */
	private function slugMatch(iterable $entities, string $slug): ?string {
		foreach ($entities as $entity) {
			if (strcasecmp($entity->getSlug(), $slug) === 0) {
				return (string)$entity->getId();
			}
		}

		return null;
	}//end slugMatch()
}//end class
