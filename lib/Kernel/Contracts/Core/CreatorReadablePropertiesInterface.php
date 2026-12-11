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
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * What the federation API (Integrations) asks of Core's property rules when it serves an object-scope share.
 *
 * Implemented by Service/Federation/CreatorPropertyFilter and bound in CoreServiceBindings.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */
interface CreatorReadablePropertiesInterface {

	/**
	 * The rendered object with only the properties the share's creator may read.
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
