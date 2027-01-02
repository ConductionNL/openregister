<?php

/**
 * ProvidedTextRequest hands on its entity types and policy context as extraction options.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\ProvidedText;
use OCA\OpenRegister\Files\Service\ProvidedTextRequest;
use PHPUnit\Framework\TestCase;

class ProvidedTextRequestTest extends TestCase {

	/**
	 * The options carry the request's entity types and policy context, and never force a re-extraction.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @return void
	 */
	public function testExtractionOptionsCarryEntityTypesAndPolicyContext(): void {
		$request = new ProvidedTextRequest(fileId: 7, provided: new ProvidedText(text: 'Jan Jansen'), entityTypes: ['PERSON'], policyContext: ['requestRef' => 'r-1']);

		$options = $request->extractionOptions();

		$this->assertSame(['PERSON'], $options->entityTypes);
		$this->assertSame(['requestRef' => 'r-1'], $options->policyContext);
		$this->assertFalse($options->forceReExtract);
	}//end testExtractionOptionsCarryEntityTypesAndPolicyContext()

	/**
	 * A request without entity types asks for all of them, with an empty policy context.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @return void
	 */
	public function testDefaultsAskForAllEntityTypes(): void {
		$options = (new ProvidedTextRequest(fileId: 7, provided: new ProvidedText(text: 'x')))->extractionOptions();

		$this->assertNull($options->entityTypes);
		$this->assertSame([], $options->policyContext);
	}//end testDefaultsAskForAllEntityTypes()
}//end class
