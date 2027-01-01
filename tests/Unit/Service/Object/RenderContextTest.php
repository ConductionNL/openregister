<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Object\RenderContext;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * withExtend gives a new context that differs only in what it extends.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
class RenderContextTest extends TestCase {

	public function testWithExtendChangesOnlyTheExtend(): void {
		$preloads = new RenderPreloads(registers: ['r'], schemas: ['s'], objects: ['o']);
		$path     = new RenderPath(depth: 2, visitedIds: ['uuid-1']);
		$context  = new RenderContext(
			selection: new RenderSelection(extend: ['owner'], filter: ['status'], fields: ['title'], unset: ['secret']),
			preloads: $preloads,
			path: $path,
			rbac: false
		);

		$extended = $context->withExtend(['owner', 'files']);

		$this->assertNotSame($context, $extended);
		$this->assertSame(['owner', 'files'], $extended->selection->extend);
		$this->assertSame(['status'], $extended->selection->filter);
		$this->assertSame(['title'], $extended->selection->fields);
		$this->assertSame(['secret'], $extended->selection->unset);
		$this->assertSame($preloads, $extended->preloads);
		$this->assertSame($path, $extended->path);
		$this->assertFalse($extended->rbac);
		$this->assertSame(['owner'], $context->selection->extend);
	}

	public function testExtendCanBeAStringOrCleared(): void {
		$context = new RenderContext(
			selection: new RenderSelection(extend: 'owner', filter: null, fields: null, unset: null),
			preloads: new RenderPreloads(registers: null, schemas: null, objects: null),
			path: new RenderPath(depth: 0, visitedIds: null),
			rbac: true
		);

		$this->assertSame('files', $context->withExtend('files')->selection->extend);
		$this->assertNull($context->withExtend(null)->selection->extend);
		$this->assertTrue($context->withExtend(null)->rbac);
		$this->assertNull($context->withExtend(null)->selection->fields);
	}
}
