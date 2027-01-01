<?php

/**
 * ContextDataInfo: the data info an all-errors validation error carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\ContextDataInfo;
use Opis\JsonSchema\Info\DataInfo;
use Opis\JsonSchema\SchemaLoader;
use Opis\JsonSchema\ValidationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The data info of a context and of every parent context, the same as DataInfo::fromContext().
 */
#[CoversClass(ContextDataInfo::class)]
final class ContextDataInfoTest extends TestCase {

	/**
	 * A root context has no parent info and carries the root data at the empty path.
	 *
	 * @return void
	 */
	public function testARootContextCarriesItsDataAndNoParent(): void {
		$data    = (object)['name' => 'Zaak'];
		$context = new ValidationContext($data, new SchemaLoader());

		$info = (new ContextDataInfo())->of(context: $context);

		$this->assertSame($data, $info->value());
		$this->assertSame('object', $info->type());
		$this->assertSame($data, $info->root());
		$this->assertSame([], $info->path());
		$this->assertNull($info->parent());
	}//end testARootContextCarriesItsDataAndNoParent()

	/**
	 * A nested context carries the data at its own path, and the info of every parent up to the root.
	 *
	 * @return void
	 */
	public function testANestedContextCarriesEveryParent(): void {
		$root   = (object)['items' => [(object)['amount' => 5]]];
		$parent = new ValidationContext($root, new SchemaLoader());
		$parent->pushDataPath('items');
		$child = $parent->newInstance($root->items, null);
		$child->pushDataPath(0);
		$grandchild = $child->newInstance($root->items[0], null);
		$grandchild->pushDataPath('amount');

		$info = (new ContextDataInfo())->of(context: $grandchild);

		$this->assertSame(5, $info->value());
		$this->assertSame('integer', $info->type());
		$this->assertSame(['amount'], $info->path());
		$this->assertSame($root->items[0], $info->parent()?->value());
		$this->assertSame([0], $info->parent()?->path());
		$this->assertSame($root->items, $info->parent()?->parent()?->value());
		$this->assertSame(['items'], $info->parent()?->parent()?->path());
		$this->assertNull($info->parent()?->parent()?->parent());
	}//end testANestedContextCarriesEveryParent()

	/**
	 * The result equals the library's own DataInfo::fromContext(), parents included.
	 *
	 * @return void
	 */
	public function testItMatchesTheLibrarysOwnDataInfo(): void {
		$root   = (object)['a' => (object)['b' => 'text']];
		$parent = new ValidationContext($root, new SchemaLoader());
		$parent->pushDataPath('a');
		$child = $parent->newInstance($root->a, null);
		$child->pushDataPath('b');

		$this->assertEquals(DataInfo::fromContext($child), (new ContextDataInfo())->of(context: $child));
		$this->assertEquals(DataInfo::fromContext($parent), (new ContextDataInfo())->of(context: $parent));
	}//end testItMatchesTheLibrarysOwnDataInfo()
}//end class
