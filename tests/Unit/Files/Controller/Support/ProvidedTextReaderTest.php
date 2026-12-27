<?php

/**
 * Unit tests for ProvidedTextReader and AnonymizeRequestOptions::documentFor.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Files\Controller\Support\AnonymizeRequestOptions;
use OCA\OpenRegister\Files\Controller\Support\ProvidedTextReader;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The provided-text request and the document anonymisation built from the request.
 */
class ProvidedTextReaderTest extends TestCase {

	/**
	 * A request whose getParams and getParam answer from these parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return IRequest The request.
	 */
	private function requestWith(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);
		return $request;
	}//end requestWith()

	/**
	 * The body's text and the JSON policy context end up on the request for the file.
	 *
	 * @return void
	 */
	public function testRequestCarriesTheBodyTextAndPolicyContext(): void {
		$reader = new ProvidedTextReader(
			request: $this->requestWith(params: ['text' => 'Jan Jansen', 'policyContext' => '{"purpose":"wob"}'])
		);

		$request = $reader->requestFor(fileId: 42);

		$this->assertSame(expected: 42, actual: $request->fileId);
		$this->assertSame(expected: 'Jan Jansen', actual: $request->text);
		$this->assertSame(expected: ['purpose' => 'wob'], actual: $request->policyContext);
	}//end testRequestCarriesTheBodyTextAndPolicyContext()

	/**
	 * A body without text is refused.
	 *
	 * @return void
	 */
	public function testMissingTextIsRefused(): void {
		$reader = new ProvidedTextReader(request: $this->requestWith(params: []));

		$this->expectException(exception: InvalidArgumentException::class);
		$reader->requestFor(fileId: 42);
	}//end testMissingTextIsRefused()

	/**
	 * The anonymisation takes the plan's entities and profile and the request's options.
	 *
	 * @return void
	 */
	public function testDocumentForCombinesThePlanWithTheRequestOptions(): void {
		$options = new AnonymizeRequestOptions(
			request: $this->requestWith(params: ['scope' => 'dossier', 'dossierKey' => 'd-1'])
		);

		$document = $options->documentFor(plan: [[['text' => 'Jan']], ['name' => 'wob']]);

		$this->assertSame(expected: [['text' => 'Jan']], actual: $document->entities);
		$this->assertSame(expected: ['name' => 'wob'], actual: $document->profile);
		$this->assertSame(expected: $options->scope(), actual: $document->scope);
		$this->assertSame(expected: $options->dossierKey(), actual: $document->fileKey);
		$this->assertSame(expected: $options->preserveStructure(), actual: $document->preserveStructure);
	}//end testDocumentForCombinesThePlanWithTheRequestOptions()
}//end class
