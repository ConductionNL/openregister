<?php

/**
 * OpenRegister Example Set Engine Reads
 *
 * What an example set row asks of the rest of the app: the object it names and whether its dates hold.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;


/**
 * Hands a row the object it names and the verdict on its dates.
 */
final class ExampleSetEngineReads {

	/**
	 * The object a row names, read unscoped. Null when the uuid is blank or the read fails.
	 *
	 * @param \Psr\Container\ContainerInterface $container Hands out the object layer.
	 * @param string                              $uuid      The object's uuid from the row.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity|null
	 */
	public function object(object $container, string $uuid): ?object {
		return (new ExampleSetRowObject())->of(container: $container, uuid: $uuid);
	}//end object()

	/**
	 * Why a date field cannot be used, or ''.
	 *
	 * @param string $field     The field name.
	 * @param mixed  $value     The filled value.
	 * @param mixed  $notBefore The install day for an end, which may not lie before it; null for a start.
	 *
	 * @return string
	 */
	public function dateRefusal(string $field, mixed $value, mixed $notBefore): string {
		return (new ExampleSetDateRefusal())->of(field: $field, value: $value, notBefore: $notBefore);
	}//end dateRefusal()

}//end class
