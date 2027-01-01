<?php

/**
 * OpenRegister AnonymizeRequestOptions
 *
 * The options of POST /api/files/{fileId}/anonymize as the request carries
 * them: the placeholder-numbering scope, the dossier key and the PDF-only
 * preserveStructure switch, each with its default.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCP\IRequest;

/**
 * Reads the anonymisation options from the request.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
final class AnonymizeRequestOptions {
	/**
	 * Bundle the request.
	 *
	 * @param IRequest $request The anonymize request.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The placeholder-numbering scope from the request: 'dossier', or 'document' for anything else.
	 *
	 * @return string The scope.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function scope(): string {
		if ((string)$this->request->getParam('scope', 'document') === 'dossier') {
			return 'dossier';
		}

		return 'document';
	}//end scope()

	/**
	 * The stable dossier folder key from the request, null when absent or empty.
	 *
	 * @return string|null The key.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function dossierKey(): ?string {
		$fileKeyParam = $this->request->getParam('dossierKey', null);
		if ($fileKeyParam === null || $fileKeyParam === '') {
			return null;
		}

		return (string)$fileKeyParam;
	}//end dossierKey()

	/**
	 * The PDF-only preserveStructure option (REQ-ORTPR-004): null (auto) when absent or empty.
	 *
	 * @return bool|null The option.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function preserveStructure(): ?bool {
		$preserveOptionParam = $this->request->getParam('preserveStructure', null);
		if ($preserveOptionParam === null || $preserveOptionParam === '') {
			return null;
		}

		return filter_var($preserveOptionParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
	}//end preserveStructure()

	/**
	 * The document anonymisation for a plan, with the options of this request.
	 *
	 * @param array $plan The planned entities (index 0) and profile (index 1).
	 *
	 * @return DocumentAnonymization The anonymisation to run.
	 */
	public function documentFor(array $plan): DocumentAnonymization {
		return new DocumentAnonymization(
			entities: $plan[0],
			scope: $this->scope(),
			fileKey: $this->dossierKey(),
			preserveStructure: $this->preserveStructure(),
			profile: $plan[1]
		);
	}//end documentFor()
}//end class
