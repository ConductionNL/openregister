<?php

/**
 * OpenRegister Handoff Aggregate Grouper
 *
 * Selects the members of an aggregate handoff, splits them into groups and derives each group's
 * idempotency key. Pure: it reads plain object arrays, so it needs no Nextcloud to test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

/**
 * Groups the member objects of an aggregate handoff.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
 */
final class HandoffAggregateGrouper {

	/**
	 * Select the members and split them into groups.
	 *
	 * @param string                           $handoffId The handoff entry id, part of every key.
	 * @param HandoffAggregate                 $aggregate The aggregate block.
	 * @param list<array<string, mixed>>       $objects   Candidate objects; each carries an `id` (or `uuid`).
	 *
	 * @return list<array{group: array<string, mixed>, members: list<array<string, mixed>>, memberIds: list<string>, idempotencyKey: string}>
	 *     One entry per group, in the order its first member was seen.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function group(string $handoffId, HandoffAggregate $aggregate, array $objects): array {
		$groups = [];
		foreach ($objects as $object) {
			$memberId = $this->memberId(object: $object);
			if ($memberId === null || $this->matches(select: $aggregate->select, object: $object) === false) {
				continue;
			}

			$values = [];
			foreach ($aggregate->groupBy as $property) {
				$values[$property] = ($object[$property] ?? null);
			}

			$slot = json_encode($values, JSON_THROW_ON_ERROR);
			if (isset($groups[$slot]) === false) {
				$groups[$slot] = ['group' => $values, 'members' => [], 'memberIds' => []];
			}

			$groups[$slot]['members'][]   = $object;
			$groups[$slot]['memberIds'][] = $memberId;
		}

		$result = [];
		foreach ($groups as $group) {
			sort($group['memberIds'], SORT_STRING);
			$group['idempotencyKey'] = $this->idempotencyKey(handoffId: $handoffId, memberIds: $group['memberIds']);
			$result[] = $group;
		}

		return $result;

	}//end group()

	/**
	 * The key of one batch: the handoff id and the sorted member ids, hashed.
	 *
	 * @param string       $handoffId The handoff entry id.
	 * @param list<string> $memberIds The member ids, in any order.
	 *
	 * @return string A sha256 hex digest; the same members give the same key.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md#requirement-a-handoff-can-deliver-an-aggregate-of-objects-as-one-payload
	 */
	public function idempotencyKey(string $handoffId, array $memberIds): string {
		sort($memberIds, SORT_STRING);
		return hash(algo: 'sha256', data: $handoffId."\n".implode("\n", $memberIds));

	}//end idempotencyKey()

	/**
	 * Whether an object equals every selected value.
	 *
	 * @param array<string, mixed> $select The selection.
	 * @param array<string, mixed> $object The candidate.
	 *
	 * @return bool True when it is a member.
	 */
	private function matches(array $select, array $object): bool {
		foreach ($select as $property => $value) {
			if (array_key_exists($property, $object) === false || $object[$property] !== $value) {
				return false;
			}
		}

		return true;

	}//end matches()

	/**
	 * The member's id: `id`, else `uuid`.
	 *
	 * @param array<string, mixed> $object The candidate.
	 *
	 * @return string|null The id, or null when it has none.
	 */
	private function memberId(array $object): ?string {
		foreach (['id', 'uuid'] as $key) {
			$value = ($object[$key] ?? null);
			if (is_string($value) === true && $value !== '') {
				return $value;
			}

			if (is_int($value) === true) {
				return (string) $value;
			}
		}

		return null;

	}//end memberId()
}//end class
