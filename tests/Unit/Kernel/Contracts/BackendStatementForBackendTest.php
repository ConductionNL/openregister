<?php

/**
 * Direct tests for BackendStatement::forBackend(): the product declares the statement for its own backends,
 * every other backend reports what the administrator stated.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\BackendStatement::class)]
final class BackendStatementForBackendTest extends TestCase {

	/**
	 * A product-declared backend ignores what was stored and declares exclusion and no retention.
	 *
	 * @param string $backend The backend.
	 * @param string $source  The OpenAnonymiser source.
	 *
	 * @return void
	 */
	#[DataProvider('productBackends')]
	public function testAProductBackendIsDeclaredByTheProduct(string $backend, string $source): void {
		$statement = BackendStatement::forBackend($backend, $source, ['trainingUse' => 'permitted', 'retention' => 'P1Y']);

		$this->assertSame('excluded', $statement->trainingUse);
		$this->assertSame('none', $statement->retention);
		$this->assertTrue($statement->productDeclared);
		$this->assertSame(['trainingUse' => 'excluded', 'retention' => 'none', 'declaredBy' => 'product'], $statement->jsonSerialize());
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function productBackends(): array {
		return [
			'regex, any source'           => ['regex', 'external'],
			'internal openanonymiser'     => ['openanonymiser', 'internal'],
			'openanonymiser, blank source' => ['openanonymiser', ''],
		];
	}

	/**
	 * Any other backend reports the stored statement, declared by the administrator.
	 *
	 * @param string $backend The backend.
	 * @param string $source  The OpenAnonymiser source.
	 *
	 * @return void
	 */
	#[DataProvider('statedBackends')]
	public function testAnyOtherBackendReportsTheStoredStatement(string $backend, string $source): void {
		$statement = BackendStatement::forBackend($backend, $source, ['trainingUse' => 'permitted', 'retention' => 'P30D']);

		$this->assertSame('permitted', $statement->trainingUse);
		$this->assertSame('P30D', $statement->retention);
		$this->assertFalse($statement->productDeclared);
		$this->assertSame('administrator', $statement->jsonSerialize()['declaredBy']);
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function statedBackends(): array {
		return [
			'external openanonymiser' => ['openanonymiser', 'external'],
			'presidio'                => ['presidio', 'internal'],
			'llm'                     => ['llm', ''],
			'hybrid'                  => ['hybrid', 'internal'],
			'unknown name'            => ['Regex', 'internal'],
		];
	}

	/**
	 * Nothing stored for a stated backend reads unknown on both counts.
	 *
	 * @return void
	 */
	public function testAStatedBackendWithNothingStoredIsUnknown(): void {
		$statement = BackendStatement::forBackend('presidio', 'internal', null);

		$this->assertSame(['trainingUse' => 'unknown', 'retention' => 'unknown'], $statement->toStored());
		$this->assertFalse($statement->productDeclared);
	}
}//end class
