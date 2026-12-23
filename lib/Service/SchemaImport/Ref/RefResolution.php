<?php

/**
 * OpenRegister Schema Import — the result of resolving one document's references.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

/**
 * Properties with local non-object refs inlined and unresolvable refs kept as strings, plus the
 * reference list the wizard shows (property, array, ref, resolvedUrl, title, suggested, boundTo)
 * and the warnings with their paths (code, path, ref, resolvedUrl).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class RefResolution {

	/**
	 * The properties after resolution.
	 *
	 * @var array<string, mixed>
	 */
	public array $properties = [];

	/**
	 * The reference list.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $references = [];

	/**
	 * The warnings.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $warnings = [];

}//end class
