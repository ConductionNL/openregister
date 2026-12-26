<?php

/**
 * Unit tests for ShareFields: the object properties a federated share serves
 * when it names them, and the shares that may name them.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Federation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Service\Federation\ShareFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Federation\ShareFields
 * @uses \OCA\OpenRegister\Db\FederatedShare
 */
final class ShareFieldsTest extends TestCase {

	private const OBJECT = [
		'id' => 'u-1',
		'title' => 'Omgevingsvergunning Dorpsstraat 1',
		'status' => 'open',
		'internalNote' => 'call back after the hearing',
		'@self' => ['id' => 'u-1', 'register' => '3', 'schema' => '9'],
	];

	public function testAShareWithAFieldListServesOnlyThoseFieldsAndItsIdentity(): void {
		$this->assertSame(
			['id' => 'u-1', 'title' => 'Omgevingsvergunning Dorpsstraat 1', 'status' => 'open', '@self' => self::OBJECT['@self']],
			ShareFields::shape(rendered: self::OBJECT, fields: ['title', 'status'])
		);
	}

	public function testAShareWithoutAFieldListServesTheWholeObject(): void {
		$this->assertSame(self::OBJECT, ShareFields::shape(rendered: self::OBJECT, fields: null));
	}

	public function testANamedFieldTheObjectLacksIsSimplyAbsent(): void {
		$this->assertSame(['id' => 'u-1', '@self' => self::OBJECT['@self']], ShareFields::shape(rendered: self::OBJECT, fields: ['phone']));
	}

	public function testNothingRequestedMeansEveryField(): void {
		$this->assertNull(ShareFields::declared(requested: null, permissions: 'read-write'));
		$this->assertNull(ShareFields::declared(requested: [], permissions: 'read'));
		$this->assertNull(ShareFields::declared(requested: '', permissions: 'read'));
	}

	public function testARequestedListIsKeptDeduplicated(): void {
		$this->assertSame(['title', 'status'], ShareFields::declared(requested: ['title', 'status', 'title'], permissions: 'read'));
	}

	public function testAFieldListCannotBeCombinedWithWriting(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('read-only');
		ShareFields::declared(requested: ['title'], permissions: 'read-write');
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function malformedLists(): array {
		return [
			'a string' => ['title'],
			'a map' => [['a' => 'title']],
			'a number in the list' => [['title', 3]],
			'an empty name' => [['title', ' ']],
		];
	}

	#[DataProvider('malformedLists')]
	public function testAMalformedListIsRefused(mixed $requested): void {
		$this->expectException(InvalidArgumentException::class);
		ShareFields::declared(requested: $requested, permissions: 'read');
	}

	public function testAFieldTheSchemaDoesNotDefineIsNamed(): void {
		$properties = ['title' => ['type' => 'string'], 'status' => ['type' => 'string']];
		$this->assertNull(ShareFields::unknown(fields: ['title', 'status'], properties: $properties));
		$this->assertSame('phone', ShareFields::unknown(fields: ['title', 'phone'], properties: $properties));
	}

	public function testAStoredShareAnswersItsList(): void {
		$share = new FederatedShare();
		$this->assertNull(ShareFields::of(share: $share));

		$share->setFields(['title']);
		$this->assertSame(['title'], ShareFields::of(share: $share));
	}
}//end class
