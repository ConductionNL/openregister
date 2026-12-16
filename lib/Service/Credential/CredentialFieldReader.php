<?php

/**
 * CredentialFieldReader: the field-aware read of a multi-field credential.
 *
 * A keepiq secret carries more than one value: a plaintext `url`, an encrypted
 * `login`, the encrypted `key` and an encrypted `additionalFields` JSON object
 * (a secret request fills any named member there). {@see CredentialSecretReaderInterface::get()}
 * returns the `key` alone, so a consumer that needs "this credential's URL,
 * client id and HMAC secret" could not ask for them (#4009). This interface is
 * the read alongside it; `get()` stays the single-value path so nothing existing
 * changes.
 *
 * Every field carries its sensitivity: `secret: false` marks a value an operator
 * may see (the configured URL, a client id or login), `secret: true` a value that
 * must never be rendered, logged or persisted (the key and every additional member,
 * whose sensitivity the store cannot know, so it errs closed).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * Reads every named field a credential's secret store holds for it.
 */
interface CredentialFieldReader {
	/**
	 * Field name of the primary secret (the value {@see CredentialSecretReaderInterface::get()} returns).
	 *
	 * @var string
	 */
	public const FIELD_KEY = 'key';

	/**
	 * Field name of the login / client id.
	 *
	 * @var string
	 */
	public const FIELD_LOGIN = 'login';

	/**
	 * Field name of the configured URL.
	 *
	 * @var string
	 */
	public const FIELD_URL = 'url';

	/**
	 * Retrieve every stored field of a credential, or null when nothing is stored.
	 *
	 * @param string $uuid  The owning `credential` object's UUID (the vault key).
	 * @param string $scope The credential scope (`personal`|`organisation`); selects the vault owner.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields by name, or null when absent
	 *                                                                 or unreadable (fail closed). Never logged.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function getFields(string $uuid, string $scope = 'personal'): ?array;
}//end interface
