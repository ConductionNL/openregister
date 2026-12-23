<?php

/**
 * OpenRegister Schema Import — ReimportPlan.
 *
 * The definition and provenance a reimport writes, with the change set once the gate classified it.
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

use OCA\OpenRegister\Service\Schema\SchemaChangeSet;

/**
 * One reimport on its way to the store.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class ReimportPlan {

	/**
	 * The merged properties to write.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $properties;

	/**
	 * The refreshed importSource block.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $importSource;

	/**
	 * The classified change, once the gate passed it.
	 *
	 * @var SchemaChangeSet|null
	 */
	public readonly ?SchemaChangeSet $changeSet;

	/**
	 * Constructor.
	 *
	 * @param ReimportRequest      $request The request.
	 * @param array<string, mixed> $result  properties, importSource and optionally changeSet.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function __construct(
		public readonly ReimportRequest $request,
		array $result,
	) {
		$this->properties = (array) ($result['properties'] ?? []);
		$this->importSource = (array) ($result['importSource'] ?? []);
		$this->changeSet = ($result['changeSet'] ?? null);
	}//end __construct()

	/**
	 * The same plan carrying the classified change.
	 *
	 * @param SchemaChangeSet $changeSet The change set.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function withChangeSet(SchemaChangeSet $changeSet): self {
		$result = ['properties' => $this->properties, 'importSource' => $this->importSource, 'changeSet' => $changeSet];
		return new self(request: $this->request, result: $result);
	}//end withChangeSet()

}//end class
