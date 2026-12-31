<?php

/**
 * AnonymizeRequestOptions: the anonymise endpoint's request options.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the anonymise endpoint request options (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\AnonymizeRequestOptions;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AnonymizeRequestOptions.
 */
class AnonymizeRequestOptionsTest extends TestCase {

	/**
	 * Options over a request carrying these parameters.
	 *
	 * @param array $params The request parameters.
	 *
	 * @return AnonymizeRequestOptions
	 */
	private function options(array $params): AnonymizeRequestOptions {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => array_key_exists($key, $params) ? $params[$key] : $default
		);
		return new AnonymizeRequestOptions(request: $request);
	}

	/**
	 * Only 'dossier' selects the dossier scope; anything else is a document.
	 *
	 * @return void
	 */
	public function testScope(): void {
		$this->assertSame('dossier', $this->options(['scope' => 'dossier'])->scope());
		$this->assertSame('document', $this->options([])->scope());
		$this->assertSame('document', $this->options(['scope' => 'Dossier'])->scope());
		$this->assertSame('document', $this->options(['scope' => 'everything'])->scope());
	}

	/**
	 * The dossier key is passed through as a string; null or empty means none.
	 *
	 * @return void
	 */
	public function testDossierKey(): void {
		$this->assertSame('abc', $this->options(['dossierKey' => 'abc'])->dossierKey());
		$this->assertSame('42', $this->options(['dossierKey' => 42])->dossierKey());
		$this->assertNull($this->options(['dossierKey' => ''])->dossierKey());
		$this->assertNull($this->options([])->dossierKey());
	}

	/**
	 * preserveStructure reads booleans loosely and leaves unknown values unset.
	 *
	 * @return void
	 */
	public function testPreserveStructure(): void {
		$this->assertTrue($this->options(['preserveStructure' => 'true'])->preserveStructure());
		$this->assertTrue($this->options(['preserveStructure' => '1'])->preserveStructure());
		$this->assertFalse($this->options(['preserveStructure' => 'false'])->preserveStructure());
		$this->assertFalse($this->options(['preserveStructure' => '0'])->preserveStructure());
		$this->assertNull($this->options(['preserveStructure' => 'maybe'])->preserveStructure());
		$this->assertNull($this->options(['preserveStructure' => ''])->preserveStructure());
		$this->assertNull($this->options([])->preserveStructure());
	}
}
