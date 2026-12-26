<?php

/**
 * OpenRegister Example Set Row Reads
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Hands a row the object it names and the verdict on its dates.
 */
final class ExampleSetRowReads {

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
	 * @param string               $field   The field name.
	 * @param mixed                $value   The filled value.
	 * @param array<string, mixed> $context The context; `today` is the install day.
	 * @param bool                 $isEnd   Whether the date is an end.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An end and a start differ in one rule only.
	 */
	public function dateRefusal(string $field, mixed $value, array $context, bool $isEnd): string {
		return (new ExampleSetDateRefusal())->of(field: $field, value: $value, context: $context, isEnd: $isEnd);
	}//end dateRefusal()

}//end class
