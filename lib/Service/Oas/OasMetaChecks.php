<?php

/**
 * OasMetaChecks: what the OAS 3.1 meta-schema check of a generated document uses.
 *
 * The meta-schema validator and the per-document verdict cache travel together:
 * OasService hands both to the integrity validator and to nothing else, so they
 * reach it as one value and OasService takes four constructor parameters, not five.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

/**
 * The meta-schema validator and its verdict cache, each optional.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
final class OasMetaChecks
{

	/**
	 * Constructor.
	 *
	 * @param OasRequestValidator|null $validator Validates a document against the vendored OAS 3.1 meta-schema;
	 *                                            null skips the meta-schema check.
	 * @param OasMetaSchemaCheck|null  $verdicts  Remembers the meta-schema verdict per document; null judges every time.
	 */
	public function __construct(
		public readonly ?OasRequestValidator $validator=null,
		public readonly ?OasMetaSchemaCheck $verdicts=null,
	) {
	}//end __construct()

	/**
	 * The integrity validator that runs these checks.
	 *
	 * @return OasIntegrityValidator A fresh validator, so each generator keeps its own report.
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function integrityValidator(): OasIntegrityValidator {
		return new OasIntegrityValidator(metaValidator: $this->validator, metaSchemaCheck: $this->verdicts);
	}//end integrityValidator()
}//end class
