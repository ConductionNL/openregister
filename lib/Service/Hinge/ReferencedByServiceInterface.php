<?php

/**
 * ReferencedByServiceInterface: what callers outside lib/Service use of ReferencedByService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hinge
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

namespace OCA\OpenRegister\Service\Hinge;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The part of ReferencedByService that code outside lib/Service uses.
 */
interface ReferencedByServiceInterface {

	/**
	 * Read the records that reference one object, grouped by schema.
	 *
	 * @param ObjectEntity             $object  The object being read as the hinge.
	 * @param ReferencedByRequest|null $request The paging query and the access flag; the first page with access applied when null.
	 *
	 * @return array{object: array, groups: array<int, array>, total: int}
	 *                                                                    The grouped reverse view.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function getReferencingGroups(ObjectEntity $object, ?ReferencedByRequest $request=null): array;
}//end interface
