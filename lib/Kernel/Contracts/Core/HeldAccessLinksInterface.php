<?php

/**
 * OpenRegister HeldAccessLinksInterface
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contracts
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Stored access links by id and uuid, for a caller outside Core that keeps a record of links it minted.
 *
 * Core binds it; the example-set loader (Configuration) asks it whether a minted link is still there,
 * and removes the link again, without naming the link entity or its mapper.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
interface HeldAccessLinksInterface {

	/**
	 * The stored link under this id, or null when there is none or it carries another uuid.
	 *
	 * @param int    $id   The row id.
	 * @param string $uuid The uuid the link was minted with.
	 *
	 * @return HeldAccessLink|null
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function heldLink(int $id, string $uuid): ?HeldAccessLink;

	/**
	 * Delete the stored link under this id and uuid; nothing happens when it is already gone.
	 *
	 * @param int    $id   The row id.
	 * @param string $uuid The uuid the link was minted with.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the row cannot be read or deleted.
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	public function removeLink(int $id, string $uuid): void;
}//end interface
