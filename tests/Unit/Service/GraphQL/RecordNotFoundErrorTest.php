<?php

/**
 * Unit tests for RecordNotFoundError.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

use GraphQL\Error\Error;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLErrorFormatter;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use OCA\OpenRegister\Service\GraphQL\RecordNotFoundError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The one NOT_FOUND error the resolver raises and the formatter hands out.
 */
#[CoversClass(RecordNotFoundError::class)]
#[UsesClass(GraphQLResolver::class)]
#[UsesClass(GraphQLErrorFormatter::class)]
final class RecordNotFoundErrorTest extends TestCase {

	/**
	 * The error names the type and the id and carries the NOT_FOUND code.
	 *
	 * @return void
	 */
	public function testTheErrorNamesTheRecordAndCarriesTheCode(): void {
		$error = RecordNotFoundError::of(type: 'Melding', id: 'melding-1');

		$this->assertInstanceOf(Error::class, $error);
		$this->assertSame("Melding with ID 'melding-1' not found", $error->getMessage());
		$this->assertSame(['code' => 'NOT_FOUND'], $error->getExtensions());
	}//end testTheErrorNamesTheRecordAndCarriesTheCode()

	/**
	 * The resolver and the formatter both hand out this same error.
	 *
	 * @return void
	 */
	public function testTheResolverAndTheFormatterHandOutTheSameError(): void {
		$expected = RecordNotFoundError::of(type: 'Zaak', id: '42');

		foreach ([GraphQLResolver::recordNotFound(type: 'Zaak', id: '42'), GraphQLErrorFormatter::notFound('Zaak', '42')] as $error) {
			$this->assertSame($expected->getMessage(), $error->getMessage());
			$this->assertSame($expected->getExtensions(), $error->getExtensions());
		}
	}//end testTheResolverAndTheFormatterHandOutTheSameError()
}//end class
