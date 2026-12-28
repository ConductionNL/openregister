<?php

/**
 * OpenRegister Example Set Row Objects
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads the object an example-set row names, as an install reads it.
 *
 * ExampleSetEngineRows::objectOfRow() builds it with new and delegates here.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-a-history-by-named-people
 */
final class ExampleSetRowObjects {

	/**
	 * The object a row names, read raw, without an audit entry, with rbac and multitenancy off.
	 *
	 * Null when the uuid is blank or the read fails.
	 *
	 * @param ContainerInterface $container Hands out the object layer on first use.
	 * @param string             $uuid      The object's uuid from the row.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-a-history-by-named-people
	 */
	public function objectOfRow(ContainerInterface $container, string $uuid): ?ObjectEntity {
		$objectLayer = $container->get(ObjectOperationsInterface::class);
		if (trim($uuid) === '') {
			return null;
		}

		$unscoped = new ObjectFindOptions(render: false, audit: false);
		try {
			return $objectLayer->find(id: $uuid, options: $unscoped, _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}
	}//end objectOfRow()
}//end class
