<?php

/**
 * Seals a line about one object into the audit hash chain, for components outside Core.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Contract\ObjectEntityInterface;

/**
 * Lets Files seal a publication without naming the audit trail's Db classes (ADR-013 Rule 1).
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
 */
interface ObjectAuditSealInterface {

	/**
	 * Write one line about an object into the hash chain, under a uuid the caller chose.
	 *
	 * The caller picks the uuid first so it can store it beside its own record
	 * inside the same transaction.
	 *
	 * @param ObjectEntityInterface $object The object the line is about.
	 * @param string                $action The audit action.
	 * @param array<string, mixed>  $fields Merged into the line's changes.
	 * @param string                $uuid   The uuid the line carries.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the line cannot be written.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-digest-is-recorded-and-sealed-when-it-becomes-public-req-pfd-001
	 */
	public function sealObjectLine(ObjectEntityInterface $object, string $action, array $fields, string $uuid): void;

	/**
	 * The chain hashes of a sealed line.
	 *
	 * @param string $uuid The line's uuid.
	 *
	 * @return array{hash: string|null, previousHash: string|null}|null The hashes, or null when the line cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function chainHashesOf(string $uuid): ?array;
}//end interface
