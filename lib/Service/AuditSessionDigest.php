<?php

/**
 * The form in which the audit trail stores a session id.
 *
 * An audit row used to carry the raw PHP session id, so a reader of the trail,
 * or a copy of the table, could take over a live session. A row now carries a
 * keyed hash of it: rows of one session still share one value, so they can be
 * grouped, but the value cannot be turned back into the id. The key is the
 * instance secret, so the same id gives another hash on another instance.
 *
 * Rows written before this change keep their raw id (decided on
 * ConductionNL/openregister#17662): the hash chain seals what was stored, and
 * the `h1:` prefix tells a hashed value apart from an old raw one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/audit-session-hash/specs/audit-trail-immutable/spec.md#requirement-an-audit-entry-stores-a-keyed-hash-of-the-session-id
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IConfig;

/**
 * Turns a session id into the value an audit row stores.
 *
 * @spec openspec/changes/audit-session-hash/specs/audit-trail-immutable/spec.md#requirement-an-audit-entry-stores-a-keyed-hash-of-the-session-id
 */
final class AuditSessionDigest {
	/**
	 * The marker in front of every hashed value, with the version of the form.
	 *
	 * @var string
	 */
	public const PREFIX = 'h1:';

	/**
	 * What the instance secret is joined with, so this key serves nothing else.
	 *
	 * @var string
	 */
	private const CONTEXT = 'openregister-audit-session';

	/**
	 * Constructor.
	 *
	 * @param IConfig $config Holds the instance secret.
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The stored form of a session id: `h1:` and the HMAC-SHA256 of the id
	 * under the instance secret, or '' when there is no session.
	 *
	 * @param string $sessionId The session id, '' without a session.
	 *
	 * @return string The value to store.
	 *
	 * @spec openspec/changes/audit-session-hash/specs/audit-trail-immutable/spec.md#requirement-an-audit-entry-stores-a-keyed-hash-of-the-session-id
	 */
	public function of(string $sessionId): string {
		if ($sessionId === '') {
			return '';
		}

		$key = self::CONTEXT.'|'.$this->config->getSystemValueString('secret', '');

		return self::PREFIX.hash_hmac('sha256', $sessionId, $key);
	}//end of()

	/**
	 * Whether a stored value is a hash in this form, not an old raw id.
	 *
	 * @param string|null $stored The stored value.
	 *
	 * @return bool True for a hashed value.
	 *
	 * @spec openspec/changes/audit-session-hash/specs/audit-trail-immutable/spec.md#requirement-an-audit-entry-stores-a-keyed-hash-of-the-session-id
	 */
	public static function isHashed(?string $stored): bool {
		return $stored !== null && preg_match('/^h1:[0-9a-f]{64}$/', $stored) === 1;
	}//end isHashed()
}//end class
