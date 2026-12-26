<?php

/**
 * OpenRegister Example Set Row Checks
 *
 * The checks every kind of example-set row shares: a date a row declares, an
 * object the set writes, and the unscoped read of an object a row names.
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Shared checks of the example-set row kinds.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
class ExampleSetRowChecks {
	/**
	 * The object a row names, read as an install reads it: raw, without an audit entry, with rbac and multitenancy off.
	 *
	 * An install runs from occ without a user, so a scoped read would miss objects a schema keeps from "Anonymous".
	 * Null when the uuid is blank or the read fails, as the party service's unscoped read answered before.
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

	/**
	 * Whether a uuid names an object this fragment writes (or an earlier fragment of the set wrote).
	 *
	 * @param mixed                $uuid    The filled value.
	 * @param array<string, mixed> $context The context; `objects` holds the set's objects by key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function isObjectOfSet(mixed $uuid, array $context): bool {
		if (is_string($uuid) === false || $uuid === '') {
			return false;
		}

		foreach ((array) ($context['objects'] ?? []) as $object) {
			if ($this->carries(object: $object, uuid: $uuid) === true) {
				return true;
			}
		}

		return false;
	}//end isObjectOfSet()

	/**
	 * Whether an object of the set carries the uuid as its id or uuid.
	 *
	 * @param mixed  $object The object, a map when it is one.
	 * @param string $uuid   The uuid.
	 *
	 * @return bool
	 */
	private function carries(mixed $object, string $uuid): bool {
		return is_array($object) === true && in_array($uuid, [($object['id'] ?? null), ($object['uuid'] ?? null)], true) === true;
	}//end carries()

	/**
	 * Why a date field cannot be used, or '': not a date, or (for an end) before the install day.
	 *
	 * @param string               $field   The field name.
	 * @param mixed                $value   The filled value.
	 * @param array<string, mixed> $context The context; `today` is the install day.
	 * @param bool                 $isEnd   Whether the date is an end, which may not lie before the install day.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An end and a start differ in one rule only; both callers name it.
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function dateRefusal(string $field, mixed $value, array $context, bool $isEnd): string {
		$moment = $this->momentOf(value: $value);
		if ($moment === null) {
			return $this->notADate(field: $field, value: $value);
		}

		if ($isEnd === true && $this->beforeDay(moment: $moment, today: ($context['today'] ?? null)) === true) {
			return $field.' "'.$value.'" lies before the install day';
		}

		return '';
	}//end dateRefusal()

	/**
	 * The moment a declared date names, or null when it names none.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function momentOf(mixed $value): ?DateTimeImmutable {
		if ($this->isBlank(value: $value) === true) {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end momentOf()

	/**
	 * The refusal for a value that is not a date: blank, or not parseable.
	 *
	 * @param string $field The field.
	 * @param mixed  $value The declared value.
	 *
	 * @return string
	 */
	private function notADate(string $field, mixed $value): string {
		if ($this->isBlank(value: $value) === true) {
			return $field.' is not a date';
		}

		return $field.' "'.$value.'" is not a date';
	}//end notADate()

	/**
	 * Whether a filled value is no text, or only blanks.
	 *
	 * @param mixed $value The filled value.
	 *
	 * @return bool
	 */
	private function isBlank(mixed $value): bool {
		return is_string($value) === false || trim($value) === '';
	}//end isBlank()

	/**
	 * Whether a moment lies on a day before the install day, in the install day's zone; false without an install day.
	 *
	 * @param DateTimeImmutable $moment The moment.
	 * @param mixed             $today  The install day, or null.
	 *
	 * @return bool
	 */
	private function beforeDay(DateTimeImmutable $moment, mixed $today): bool {
		return $today instanceof DateTimeImmutable === true
			&& $moment->setTimezone($today->getTimezone())->format('Y-m-d') < $today->format('Y-m-d');
	}//end beforeDay()
}//end class
