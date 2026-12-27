<?php

/**
 * Unit tests for ViewResultIdentity: one key per object, whether the result
 * is an array row or an entity, so the calendar merge never shows an object
 * twice.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Search\Service\ViewResultIdentity;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\TestCase;

final class ViewResultIdentityTest extends TestCase {
	public function testArrayRowIsKeyedByIdThenUuid(): void {
		$identity = new ViewResultIdentity();

		$this->assertSame('42', $identity->of(['id' => 42, 'uuid' => 'u-1']));
		$this->assertSame('u-1', $identity->of(['uuid' => 'u-1']));
	}//end testArrayRowIsKeyedByIdThenUuid()

	public function testArrayRowWithoutIdIsKeyedByItsContent(): void {
		$identity = new ViewResultIdentity();

		$this->assertSame($identity->of(['title' => 'a']), $identity->of(['title' => 'a']));
		$this->assertNotSame($identity->of(['title' => 'a']), $identity->of(['title' => 'b']));
	}//end testArrayRowWithoutIdIsKeyedByItsContent()

	public function testTwoHydrationsOfOneObjectShareAKey(): void {
		$first = new ObjectEntity();
		$first->setUuid('obj-uuid-1');
		$first->setId(7);
		$second = new ObjectEntity();
		$second->setUuid('obj-uuid-1');
		$second->setId(7);

		$identity = new ViewResultIdentity();

		$this->assertSame('obj-uuid-1', $identity->of($first));
		$this->assertSame($identity->of($first), $identity->of($second));
	}//end testTwoHydrationsOfOneObjectShareAKey()

	public function testEntityAndItsRenderedRowShareAKey(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-uuid-1');
		$entity->setId(7);

		$identity = new ViewResultIdentity();

		$this->assertSame($identity->of(['id' => 'obj-uuid-1']), $identity->of($entity));
	}//end testEntityAndItsRenderedRowShareAKey()

	public function testEntityWithoutUuidIsKeyedById(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('');
		$entity->setId(9);

		$this->assertSame('9', (new ViewResultIdentity())->of($entity));
	}//end testEntityWithoutUuidIsKeyedById()

	public function testEntityWithoutUuidPropertyOrIdFallsBackToItsInstance(): void {
		$entity = new class extends Entity {
		};

		$identity = new ViewResultIdentity();

		$this->assertSame(spl_object_hash($entity), $identity->of($entity));
	}//end testEntityWithoutUuidPropertyOrIdFallsBackToItsInstance()
}//end class
