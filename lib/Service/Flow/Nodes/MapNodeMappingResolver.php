<?php

/**
 * Finds the mapping a map step names.
 *
 * Authors name a mapping by whichever identifier they have in front of them,
 * and a flow definition is portable between instances where the numeric id
 * differs, so a slug, uuid and reference must resolve as well as the id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use RuntimeException;
use Throwable;

/**
 * Resolves a mapping by numeric id, uuid, slug or reference.
 *
 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-flow-can-transform-data-mid-walk
 */
final class MapNodeMappingResolver
{
	/**
	 * Constructor.
	 *
	 * @param MappingLookupInterface $mapper Looks mappings up by id, uuid, slug or reference.
	 */
	public function __construct(
		private readonly MappingLookupInterface $mapper,
	) {
	}//end __construct()

	/**
	 * The mapping the reference names.
	 *
	 * @param string $reference The mapping identifier.
	 *
	 * @return object The resolved mapping.
	 *
	 * @throws RuntimeException When no mapping matches.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	public function resolve(string $reference)
	{
		if (ctype_digit($reference) === true) {
			return $this->byId(reference: $reference);
		}

		// Resolving a uuid or a slug is find()'s job — it switches to matching those
		// columns for any non-numeric string. Going straight to findByRef() instead
		// consulted the `reference` column alone, so a flow naming its mapping by
		// uuid or slug died on "No mapping matches ... by id, uuid, slug or
		// reference" while the row sat there matching two of the four.
		try {
			return $this->mapper->find($reference);
		} catch (\Exception $e) {
			// Fall through to the reference lookup below.
		}

		return $this->byReference(reference: $reference);

	}//end resolve()

	/**
	 * The mapping with this numeric id.
	 *
	 * @param string $reference The mapping id, all digits.
	 *
	 * @return object The mapping.
	 *
	 * @throws RuntimeException When no mapping has that id.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	private function byId(string $reference)
	{
		try {
			return $this->mapper->find((int)$reference);
		} catch (DoesNotExistException $e) {
			throw new RuntimeException(
				sprintf('No mapping with id "%s".', $reference),
				0,
				$e
			);
		}

	}//end byId()

	/**
	 * The first mapping whose `reference` column matches.
	 *
	 * @param string $reference The mapping reference.
	 *
	 * @return object The mapping.
	 *
	 * @throws RuntimeException When no mapping matches.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	private function byReference(string $reference)
	{
		try {
			$byRef = $this->mapper->findByRef($reference);
		} catch (Throwable $e) {
			$byRef = [];
		}

		if (empty($byRef) === false) {
			return $byRef[0];
		}

		throw new RuntimeException(
			sprintf('No mapping matches "%s" by id, uuid, slug or reference.', $reference)
		);

	}//end byReference()
}//end class
