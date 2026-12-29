<?php

/**
 * OpenRegister Example Set Engine Rows
 *
 * The rows an example set writes outside the registers, through one of
 * OpenRegister's own services: tasks in the task engine, saved views. Each
 * kind is a fragment part of its own (`tasks`, `views`), checked before
 * anything is written, written once, proved and removed the same way.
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


/**
 * One kind of row an example set writes through an OpenRegister service: the
 * check and install loops are shared, each kind says how one row is refused,
 * written, proved and deleted.
 *
 * @SuppressWarnings(PHPMD.NumberOfChildren) One child per kind of row an example set writes;
 *                                            a new kind is a new child by design, and the
 *                                            shared loops stay here.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
abstract class ExampleSetEngineRows {
	/**
	 * The parts `--refresh` writes again: a saved view, a task, a note, a read state, an export and an appointment carry
	 * values that age, a party link caches its party's name and e-mail address, and a case plan's items move on as
	 * the case is worked (a refresh puts them back in their declared states). A flow is updated where it is, so a
	 * changed declaration reaches it without a new uuid. An email link carries the sender and the details its row
	 * shows, so a changed declaration reaches it. An access link and a grant are made again, so their dates follow
	 * the install day and a link revoked during a demonstration is back.
	 */
	public const REFRESHED = [
		'views',
		'tasks',
		'notes',
		'readStates',
		'exportRuns',
		'parties',
		'appointments',
		'casePlans',
		'flows',
		'emailLinks',
		'accessLinks',
		'grants',
	];

	/**
	 * The object a row names, read as an install reads it (unscoped). Null when the uuid is blank or the read fails.
	 *
	 * @param object $container The container that hands out the object layer.
	 * @param string $uuid      The object's uuid from the row.
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-a-history-by-named-people
	 */
	protected function objectOfRow(object $container, string $uuid): ?object {
		return (new ExampleSetEngineReads())->object(container: $container, uuid: $uuid);
	}//end objectOfRow()

	/**
	 * Why a date field cannot be used, or '': not a date, or (for an end) before the install day.
	 *
	 * @param string         $field The field name.
	 * @param ExampleSetDate $date  The filled value and, for an end, the install day it may not lie before.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	protected function dateRefusal(string $field, ExampleSetDate $date): string {
		return (new ExampleSetEngineReads())->dateRefusal(field: $field, date: $date);
	}//end dateRefusal()

	/**
	 * The first refusal among a row's filled date fields, in the order given, or ''.
	 *
	 * @param array<string, mixed> $data   The filled fields.
	 * @param array<string, mixed> $bounds Per date field, the install day it may not lie before, or null for a start.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	protected function firstDateRefusal(array $data, array $bounds): string {
		foreach ($bounds as $field => $notBefore) {
			if (isset($data[$field]) === false) {
				continue;
			}

			$why = $this->dateRefusal(field: (string) $field, date: new ExampleSetDate(value: $data[$field], notBefore: $notBefore));
			if ($why !== '') {
				return $why;
			}
		}

		return '';
	}//end firstDateRefusal()

	/**
	 * The fragment part and record part this kind lives in (`tasks`, `views`).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	abstract public function part(): string;

	/**
	 * The word for one row, in messages (`task`, `view`).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	abstract public function noun(): string;

	/**
	 * Why a filled row cannot be written, or ''.
	 *
	 * @param array<string, mixed> $data  The filled fields.
	 * @param array<int, string>   $users The account ids the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	abstract public function refusal(array $data, array $users): string;

	/**
	 * Why a filled row cannot be written in this run, or ''; a kind that checks a row against the set's objects or
	 * cast overrides this, every other kind answers refusal().
	 *
	 * @param FilledRow            $row     The filled fields and the account ids the set creates or adopts.
	 * @param array<string, mixed> $context The context placeholders draw on: `objects`, `cast`, `today`.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $context is the contract for the kinds that override this.
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	protected function refusalIn(FilledRow $row, array $context): string {
		return $this->refusal(data: $row->data, users: $row->users);
	}//end refusalIn()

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
	protected function isObjectOfSet(mixed $uuid, array $context): bool {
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
	 * Write one row.
	 *
	 * @param ExampleSetRow $row The row: its app, its key in the fragment and its filled fields.
	 *
	 * @return array{error: string, entry: array{uuid: string, runs?: array<string, string>, waitsOn?: array<string, string>}|null}
	 *         The record entry (a flow's also names its keyed runs), or why the write failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	abstract public function write(ExampleSetRow $row): array;

	/**
	 * Whether a written row is no longer there.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	abstract public function lost(array $entry): bool;

	/**
	 * Delete a row the set wrote.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return string `removed` (also when it was already gone) or `failed`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	abstract public function revert(array $entry): string;

	/**
	 * Whether a refresh updates a held row where it is instead of taking it away and writing it again.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function updatesInPlace(): bool {
		return false;
	}//end updatesInPlace()

	/**
	 * Update a held row where it is; a kind that updatesInPlace() overrides this.
	 *
	 * @param array<string, mixed> $entry The record entry of the earlier write.
	 * @param ExampleSetRow        $row   The row: its app, its key in the fragment and its filled fields.
	 *
	 * @return array{error: string, entry: array<string, mixed>|null} The record entry, or why the update failed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $entry is the contract for the kinds that update
	 *                                                in place; this default writes the row afresh.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function update(array $entry, ExampleSetRow $row): array {
		return $this->write(row: $row);
	}//end update()

	/**
	 * The context this part's rows are filled in: the given one, unless a part adds to it.
	 *
	 * @param array<string, mixed> $context The context placeholders draw on.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragments-flow-may-quote-its-own-uuid
	 */
	protected function fillContext(array $context): array {
		return $context;
	}//end fillContext()

	/**
	 * Check the rows of one fragment: each fills and passes refusal().
	 *
	 * @param array<string, mixed>    $fragment The fragment.
	 * @param ExampleSetFragmentCheck $check    The context placeholders draw on, the account ids the set creates or
	 *                                          adopts, and the filler.
	 *
	 * @return array<int, string> Refusals.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function checkFragment(array $fragment, ExampleSetFragmentCheck $check): array {
		$refusals = [];
		foreach (($fragment[$this->part()] ?? []) as $entry) {
			$why = $this->entryRefusal(entry: $entry, check: $check);
			if ($why !== '') {
				$refusals[] = $fragment['file'].': '.$this->noun().' "'.$entry['key'].'": '.$why;
			}
		}

		return $refusals;
	}//end checkFragment()

	/**
	 * Why one row of a fragment cannot be written, or ''. A placeholder the
	 * set cannot resolve outranks the row's own refusal.
	 *
	 * @param array<string, mixed>    $entry The declared row.
	 * @param ExampleSetFragmentCheck $check The context, accounts and filler.
	 *
	 * @return string
	 */
	private function entryRefusal(array $entry, ExampleSetFragmentCheck $check): string {
		$gaps = [];
		$data = (array) $check->values->fill(
			value: $entry['data'],
			scope: new ExampleSetFillScope(context: $this->fillContext(context: $check->context), gaps: $gaps)
		);
		$why  = $this->refusalIn(row: new FilledRow(data: $data, users: $check->users), context: $check->context);
		if ($gaps !== []) {
			return 'cannot resolve '.implode(', ', array_unique($gaps));
		}

		return $why;
	}//end entryRefusal()

	/**
	 * Write the rows of one fragment that the record does not hold, and let go of the held ones it no longer declares.
	 *
	 * @param ExampleSetFragmentWrite $write  The fragment, the context placeholders draw on and their filler.
	 * @param RecordLedger            $ledger The report (gains the outcomes under part() and `dropped`) and the record
	 *                                        (gains the rows written under part()), held by reference.
	 *
	 * @return bool Whether the record changed and is to be written.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-record-lets-go-of-a-held-entry-the-set-no-longer-declares
	 */
	public function installFragment(ExampleSetFragmentWrite $write, RecordLedger $ledger): bool {
		$fragment = $write->fragment;
		$install  = new ExampleSetRowInstall(rows: $this, refusal: $this->refusalIn(...), fill: $this->fillContext(...), values: $write->values);
		$changed  = $install->fragment(write: $write, ledger: $ledger);
		if ((new ExampleSetLetGo())->undeclared(fragment: $fragment, part: $this->part(), noun: $this->noun(), ledger: $ledger) === true) {
			$changed = true;
		}

		return $changed;
	}//end installFragment()
}//end class
