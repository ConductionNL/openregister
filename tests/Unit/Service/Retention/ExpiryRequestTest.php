<?php

/**
 * ExpiryDeclaration: per-object action, anonymisation and the @self.expires stamp.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);
namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpiryRequestInterface;
use OCA\OpenRegister\Service\Retention\ExpiryRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The Core port answers from the schema's expiry declaration.
 */
#[CoversClass(\OCA\OpenRegister\Service\Retention\ExpiryRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclarationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ExpiryRequestTest extends TestCase {

	/**
	 * A schema with the given expiry block, or none when $block is null.
	 *
	 * @param array|null $block The expiry block.
	 *
	 * @return Schema
	 */
	private static function schema(?array $block): Schema {
		$schema = new Schema();
		$schema->setProperties(['reference' => [], 'note' => []]);
		$schema->setConfiguration($block === null ? [] : ['x-openregister' => ['expiry' => $block]]);
		return $schema;
	}//end schema()

	/**
	 * The implementation is the Core port.
	 *
	 * @return void
	 */
	public function testItIsTheCorePort(): void {
		$this->assertInstanceOf(ExpiryRequestInterface::class, new ExpiryRequest());
	}//end testItIsTheCorePort()

	/**
	 * A valid block declares expiry; no block or a faulty one does not.
	 *
	 * @return void
	 */
	public function testOnlyAValidBlockDeclaresExpiry(): void {
		$request = new ExpiryRequest();

		$this->assertTrue($request->declares(schema: self::schema(block: ['action' => 'delete'])));
		$this->assertFalse($request->declares(schema: self::schema(block: null)));
		$this->assertFalse($request->declares(schema: self::schema(block: ['action' => 'shred'])));
	}//end testOnlyAValidBlockDeclaresExpiry()

	/**
	 * A declaring schema gets the requested moment; another schema ignores it.
	 *
	 * @return void
	 */
	public function testTheRequestedExpiryIsStampedOnlyWhereDeclared(): void {
		$request = new ExpiryRequest();

		$stamped = new ObjectEntity();
		$request->stampRequestedExpiry(schema: self::schema(block: ['action' => 'delete']), object: $stamped, selfData: ['expires' => '2027-01-31T00:00:00+00:00']);
		$this->assertSame('2027-01-31T00:00:00+00:00', $stamped->getExpires()?->format(DATE_ATOM));

		$ignored = new ObjectEntity();
		$request->stampRequestedExpiry(schema: self::schema(block: null), object: $ignored, selfData: ['expires' => '2027-01-31T00:00:00+00:00']);
		$this->assertNull($ignored->getExpires());
	}//end testTheRequestedExpiryIsStampedOnlyWhereDeclared()

	/**
	 * A requested moment that is not a date is refused.
	 *
	 * @return void
	 */
	public function testANonDateIsRefused(): void {
		$this->expectException(ValidationException::class);
		(new ExpiryRequest())->stampRequestedExpiry(schema: self::schema(block: ['action' => 'delete']), object: new ObjectEntity(), selfData: ['expires' => 'soon']);
	}//end testANonDateIsRefused()
}//end class
