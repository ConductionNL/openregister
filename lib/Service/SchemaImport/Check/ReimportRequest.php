<?php

/**
 * OpenRegister Schema Import — ReimportRequest.
 *
 * What a reimport request asks: apply or preview, the breaking acknowledgement, the change notice,
 * the confirmed conflicts, the properties to add and a relink.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Schema\SchemaChangeNote;

/**
 * The parameters of POST /api/schemas/{id}/reimport, read once.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class ReimportRequest {

	/**
	 * Whether the merge is written; false answers the preview.
	 *
	 * @var boolean
	 */
	public readonly bool $apply;

	/**
	 * Whether the caller acknowledged a breaking merge.
	 *
	 * @var boolean
	 */
	public readonly bool $acknowledgeBreaking;

	/**
	 * The change notice for the people who build on the schema, if any.
	 *
	 * @var string|null
	 */
	public readonly ?string $changeNotice;

	/**
	 * Property names whose conflict the caller confirmed.
	 *
	 * @var list<string>
	 */
	public readonly array $resolvedConflicts;

	/**
	 * Property names whose conflict the caller keeps at the local value.
	 *
	 * @var list<string>
	 */
	public readonly array $keptConflicts;

	/**
	 * Property names excluded at import that this update adds.
	 *
	 * @var list<string>
	 */
	public readonly array $addProperties;

	/**
	 * Another reference of the same provider to bind the schema to; empty for an ordinary update.
	 *
	 * @var string
	 */
	public readonly string $relink;

	/**
	 * Read the request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @throws InvalidArgumentException When the change notice is not a short text.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SchemaChangeNote is a stateless value factory; there is nothing to inject.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function __construct(array $params) {
		$this->apply = self::flag(value: ($params['apply'] ?? false));
		$this->acknowledgeBreaking = self::flag(value: ($params['acknowledgeBreaking'] ?? false));
		$this->changeNotice = SchemaChangeNote::of(note: ($params['changeNotice'] ?? null));
		$this->resolvedConflicts = self::names(value: ($params['resolvedConflicts'] ?? ($params['resolveConflicts'] ?? [])));
		$this->keptConflicts = self::names(value: ($params['keptConflicts'] ?? []));
		$this->addProperties = self::names(value: ($params['addProperties'] ?? []));
		$this->relink = self::text(value: ($params['relink'] ?? ''));
	}//end __construct()

	/**
	 * A boolean parameter, also when sent as a string.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return boolean
	 */
	private static function flag(mixed $value): bool {
		return filter_var($value, FILTER_VALIDATE_BOOLEAN) === true;
	}//end flag()

	/**
	 * A trimmed text parameter; anything else is empty.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

	/**
	 * A list of property names; anything else is dropped.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return list<string>
	 */
	private static function names(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_string'));
	}//end names()

}//end class
