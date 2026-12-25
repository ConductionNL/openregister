<?php

/**
 * CredentialFieldConflictException: a field update lost to a concurrent write.
 *
 * Thrown when another write of the same credential holds its lock, or when the
 * stored document no longer has the version the caller read. The caller reads
 * the credential again and retries; nothing was written.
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
 *
 * @spec openspec/changes/archive/2026-12-24-credential-field-update/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * A retryable refusal: the credential is being written, or changed since it was read.
 *
 * @spec openspec/changes/archive/2026-12-24-credential-field-update/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
 */
class CredentialFieldConflictException extends CredentialAccessDeniedException {
}//end class
