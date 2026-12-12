<?php

/**
 * Core port: the properties of a shared object that the share's creator may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * What the federation surface asks before it serves an object through a share.
 *
 * Implemented by Service/Federation/CreatorPropertyFilter, which reads the
 * property rules as the share's creator and masks explicit-reveal properties.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */
interface SharedObjectPropertiesInterface {

	/**
	 * The rendered object, kept to the properties the share's creator may read.
	 *
	 * @param FederatedShareInterface $share    The share being served.
	 * @param ObjectEntity            $object   The stored object.
	 * @param array<string, mixed>    $rendered The object as rendered.
	 *
	 * @return array<string, mixed> The rendered object, filtered.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	public function readable(FederatedShareInterface $share, ObjectEntity $object, array $rendered): array;
}//end interface
