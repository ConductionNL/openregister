<?php

/**
 * OpenRegister Example Set Views
 *
 * The saved views an example set declares, such as a saved search with a
 * count alert that a demo employee owns. A view lives in OpenRegister's view
 * table, not in a register, so the set writes it through the view service,
 * which validates its presentation and alert, and records its uuid. A view
 * belongs to one of the set's own accounts; public, others see it as well.
 * The set writes a view as its owner, so it lands in the owner's active
 * organisation as a view the owner saved would, not in the installing
 * context's. Remove deletes the views the record holds.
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

namespace OCA\OpenRegister\Search\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Search\ViewSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRow;
use Psr\Container\ContainerInterface;
use Throwable;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows;

/**
 * Checks, writes, proves and deletes the saved views of an example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
class ExampleSetViews extends ExampleSetEngineRows implements ExampleSetViewRowsInterface {
	/**
	 * The view fields a fragment may set.
	 */
	public const FIELDS = ['name', 'description', 'owner', 'isPublic', 'query', 'presentation', 'alert', 'sharedWith'];

	/**
	 * The modes a share may carry: read (may use) and write (may update).
	 */
	public const SHARE_MODES = ['read', 'write'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out Search's view writer on first use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * This writer: the saved views of a fragment.
	 *
	 * @return ExampleSetEngineRows
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function rows(): ExampleSetEngineRows {
		return $this;
	}//end rows()

	/**
	 * The fragment and record part views live in.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function part(): string {
		return 'views';
	}//end part()

	/**
	 * The word for one view, in messages.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function noun(): string {
		return 'view';
	}//end noun()

	/**
	 * Why a filled view cannot be written, or ''.
	 *
	 * @param array<string, mixed> $data  The filled view fields.
	 * @param array<int, string>   $users The account ids the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function refusal(array $data, array $users): string {
		$unknown = array_diff(array_keys($data), self::FIELDS);
		if ($unknown !== []) {
			return 'field "'.implode('", "', $unknown).'" is not a view field a set may write';
		}

		$refusal = $this->nameAndOwnerRefusal(data: $data, users: $users);
		if ($refusal === '') {
			$refusal = $this->objectFieldRefusal(data: $data);
		}

		if ($refusal === '') {
			$refusal = $this->shareRefusal(shares: ($data['sharedWith'] ?? []), users: $users);
		}

		return $refusal;
	}//end refusal()

	/**
	 * Why a view's name or owner cannot be written, or ''.
	 *
	 * @param array<string, mixed> $data  The filled view fields.
	 * @param array<int, string>   $users The account ids the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	private function nameAndOwnerRefusal(array $data, array $users): string {
		if (is_string($data['name'] ?? null) === false || trim($data['name']) === '') {
			return 'a view needs a name';
		}

		$owner = (string) ($data['owner'] ?? '');
		if (in_array($owner, $users, true) === false) {
			return 'owner "'.$owner.'" is not an account the set creates or adopts';
		}

		return '';
	}//end nameAndOwnerRefusal()

	/**
	 * Why a view's query, presentation or alert cannot be written, or ''.
	 *
	 * @param array<string, mixed> $data The filled view fields.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	private function objectFieldRefusal(array $data): string {
		foreach (['query', 'presentation', 'alert'] as $field) {
			if (isset($data[$field]) === true && is_array($data[$field]) === false) {
				return $field.' must be an object';
			}
		}

		return '';
	}//end objectFieldRefusal()

	/**
	 * Why a view's shares cannot be written, or ''.
	 *
	 * A share names one user or one group and a mode. A user must be an
	 * account the set creates or adopts, as an owner must.
	 *
	 * @param mixed              $shares The declared shares.
	 * @param array<int, string> $users  The account ids the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	private function shareRefusal(mixed $shares, array $users): string {
		if (is_array($shares) === false || array_is_list($shares) === false) {
			return 'sharedWith must be a list';
		}

		foreach ($shares as $share) {
			$refusal = $this->oneShareRefusal(share: (array) $share, users: $users);
			if ($refusal !== '') {
				return $refusal;
			}
		}

		return '';
	}//end shareRefusal()

	/**
	 * Why one share cannot be written, or ''.
	 *
	 * @param array<string, mixed> $share The share.
	 * @param array<int, string>   $users The account ids the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	private function oneShareRefusal(array $share, array $users): string {
		$user  = (string) ($share['user'] ?? '');
		$group = (string) ($share['group'] ?? '');
		if (($user === '') === ($group === '')) {
			return 'a share names one user or one group';
		}

		if ($user !== '' && in_array($user, $users, true) === false) {
			return 'share to "'.$user.'" is not an account the set creates or adopts';
		}

		$mode = (string) ($share['mode'] ?? 'read');
		if (in_array($mode, self::SHARE_MODES, true) === false) {
			return 'share mode "'.$mode.'" is not one of '.implode(', ', self::SHARE_MODES);
		}

		return '';
	}//end oneShareRefusal()

	/**
	 * Write a view through the view service, under the uuid its app and key give it.
	 *
	 * A view the set wrote before under that uuid (an earlier install that was removed without its views, or a record
	 * that was lost) is updated where it is, so the uuid every link, menu entry and route names stays valid.
	 *
	 * @param ExampleSetRow $row The row: its app, its key in the fragment and its filled fields.
	 *
	 * @return array{error: string, entry: array{uuid: string}|null} The record entry, or why the write failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	#[\Override]
	public function write(ExampleSetRow $row): array {
		$uuid = ExampleSetViewIds::uuidFor(app: $row->app, key: $row->key);
		if ($this->stored(uuid: $uuid) !== null) {
			return $this->update(entry: ['uuid' => $uuid], row: $row);
		}

		return $this->guarded(uuid: $uuid, operation: fn (): ?array => $this->seeded(uuid: $uuid, row: $row));
	}//end write()

	/**
	 * A refresh updates a view where it is.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	#[\Override]
	public function updatesInPlace(): bool {
		return true;
	}//end updatesInPlace()

	/**
	 * Update the view the record holds to its declaration; a view that is gone is written again.
	 *
	 * @param array<string, mixed> $entry The record entry, with the view's uuid.
	 * @param ExampleSetRow        $row   The row: its app, its key in the fragment and its filled fields.
	 *
	 * @return array{error: string, entry: array{uuid: string}|null} The record entry, or why the update failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	#[\Override]
	public function update(array $entry, ExampleSetRow $row): array {
		$uuid   = (string) ($entry['uuid'] ?? '');
		$stored = $this->stored(uuid: $uuid);
		if ($stored === null) {
			return $this->write(row: $row);
		}

		return $this->guarded(uuid: $uuid, operation: function () use ($uuid, $stored, $row): ?array {
			if ($this->owner()->holds(view: $stored, owner: (string) $row->data['owner']) === false) {
				return $this->rewritten(uuid: $uuid, row: $row);
			}

			return $this->reseeded(uuid: $uuid, row: $row);
		});
	}//end update()

	/**
	 * Seed the view under the uuid, as the owner the row names.
	 *
	 * @param string        $uuid The view's uuid.
	 * @param ExampleSetRow $row  The row: its filled fields, owner included.
	 *
	 * @return null The entry is the uuid itself.
	 */
	private function seeded(string $uuid, ExampleSetRow $row): null {
		$this->owner()->run(
			owner: (string) $row->data['owner'],
			operation: fn () => $this->seeding()->seed(uuid: $uuid, data: $row->data)
		);
		return null;
	}//end seeded()

	/**
	 * Reseed the stored view under the uuid to its declaration, as the owner the row names.
	 *
	 * @param string        $uuid The view's uuid.
	 * @param ExampleSetRow $row  The row: its filled fields, owner included.
	 *
	 * @return null The entry is the uuid itself.
	 */
	private function reseeded(string $uuid, ExampleSetRow $row): null {
		$this->owner()->run(
			owner: (string) $row->data['owner'],
			operation: fn () => $this->seeding()->reseed(uuid: $uuid, data: $row->data)
		);
		return null;
	}//end reseeded()

	/**
	 * Remove the stored view and write it again under the same uuid.
	 *
	 * An earlier install wrote it in the installing context's organisation: written again as its owner, under the
	 * same uuid, the owner finds it and every link and menu entry naming it holds.
	 *
	 * @param string        $uuid The view's uuid.
	 * @param ExampleSetRow $row  The row.
	 *
	 * @return array{error: string, entry: array{uuid: string}|null} The record entry, or why the write failed.
	 */
	private function rewritten(string $uuid, ExampleSetRow $row): array {
		$this->seeding()->remove(uuid: $uuid);
		return $this->write(row: $row);
	}//end rewritten()

	/**
	 * Run a write of the view under the given uuid; a throw becomes the reason it failed.
	 *
	 * @param string   $uuid      The view's uuid.
	 * @param callable $operation The write: returns the record entry it settled on, or null for the uuid itself.
	 *
	 * @return array{error: string, entry: array{uuid: string}|null} The record entry, or why the write failed.
	 */
	private function guarded(string $uuid, callable $operation): array {
		try {
			$entry = $operation();
		} catch (Throwable $e) {
			return ['error' => $e->getMessage(), 'entry' => null];
		}

		return $entry ?? ['error' => '', 'entry' => ['uuid' => $uuid]];
	}//end guarded()


	/**
	 * The stored view with this uuid, whatever organisation holds it, or null.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ViewInterface|null
	 */
	private function stored(string $uuid): ?ViewInterface {
		return $this->seeding()->stored(uuid: $uuid);
	}//end stored()

	/**
	 * Whether a written view is no longer there.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	#[\Override]
	public function lost(array $entry): bool {
		return $this->stored(uuid: (string) $entry['uuid']) === null;
	}//end lost()

	/**
	 * Delete a view the set wrote.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return string `removed` (also when it was already gone) or `failed`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-views-a-set-wrote
	 */
	#[\Override]
	public function revert(array $entry): string {
		$uuid = (string) $entry['uuid'];
		$view = $this->seeding()->stored(uuid: $uuid);
		if ($view === null) {
			return 'removed';
		}

		try {
			$this->owner()->run(owner: $this->owner()->deleter(view: $view), operation: fn () => $this->seeding()->remove(uuid: $uuid));
		} catch (Throwable) {
			return 'failed';
		}

		return 'removed';
	}//end revert()

	/**
	 * The context a view is written in: as its owner.
	 *
	 * @return ExampleSetViewOwner
	 */
	private function owner(): ExampleSetViewOwner {
		return new ExampleSetViewOwner(container: $this->container);
	}//end owner()

	/**
	 * Search's view writer, which builds the view edit and writes through the view service and store.
	 *
	 * @return ViewSeedInterface
	 */
	private function seeding(): ViewSeedInterface {
		return $this->container->get(ViewSeedInterface::class);
	}//end seeding()

}//end class
