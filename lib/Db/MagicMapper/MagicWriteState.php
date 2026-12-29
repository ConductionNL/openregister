<?php

/**
 * MagicWriteState: what the last insert of a MagicMapper did, and which announcements it holds back.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-events/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Exception\HookStoppedException;

/**
 * The per-request write state of a MagicMapper: the last write's action and replaced row, the
 * held-back insert announcements and the writes that may only land on a live row.
 *
 * Moved out of MagicMapper as one object (phpmd TooManyFields). It is a report of what just
 * happened on a per-request service, not a cache.
 *
 * @spec openspec/specs/object-events/spec.md
 */
final class MagicWriteState {

	/**
	 * What the last write did: `create` or `update`; empty before any write.
	 *
	 * @var string
	 */
	public string $lastWriteAction = '';

	/**
	 * The stored row the last insert() replaced because its identifier was taken, null when it created.
	 *
	 * @var ObjectEntity|null
	 */
	public ?ObjectEntity $replacedByLastInsert = null;

	/**
	 * Whether the next insert holds its created/updated event back.
	 *
	 * @var boolean
	 */
	public bool $deferNextAnnouncement = false;

	/**
	 * Whether the insert being announced right now holds its event back.
	 *
	 * @var boolean
	 */
	public bool $holdThisInsert = false;

	/**
	 * Insert announcements held back at the caller's request, by spl_object_id of the inserted entity.
	 *
	 * @var array<int, array{entity: ObjectEntity, target: RegisterSchema, replaced: ObjectEntity|null}>
	 */
	public array $deferredInsertAnnouncements = [];

	/**
	 * Writes that may only land on a live row, by uuid, with the refusal to throw when they cannot.
	 *
	 * @var array<string, HookStoppedException|\Throwable>
	 */
	public array $liveRowOnlyWrites = [];
}//end class
