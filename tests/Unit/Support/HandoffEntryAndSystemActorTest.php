<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for HandoffAnnotationEntry (id, label, fault, kind,
 * mapping fields and expressions) and CasePlanService's system actor. Both
 * id patterns lacked the `D` modifier, so a trailing newline passed
 * ("intake\n" as a handoff id, "dossiq\n" as an acting app); the newline
 * cases failed before the fix.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\CasePlanService;
use OCA\OpenRegister\Service\Handoff\HandoffAnnotationEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\Handoff\HandoffAnnotationEntry::class)]
#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanService::class)]
final class HandoffEntryAndSystemActorTest extends TestCase {

	private function entry(mixed $value, int $index=0): HandoffAnnotationEntry {
		return new HandoffAnnotationEntry($value, $index, null, []);
	}

	public function testAValidIdNamesTheEntry(): void {
		$entry = $this->entry(['id' => 'intake-2', 'targetSemanticType' => 'urn:task', 'mapping' => ['title' => '{{ naam }}', 7 => 'x']]);

		$this->assertTrue($entry->isObject());
		$this->assertSame('intake-2', $entry->validId());
		$this->assertSame('intake-2', $entry->label());
		$this->assertSame('Handoff "intake-2": no target', $entry->about('no target'));
		$this->assertSame(['code' => 'handoff_target', 'message' => 'Handoff "intake-2": no target'], $entry->fault('handoff_target', 'no target'));
		$this->assertSame('urn:task', $entry->kindUri());
		$this->assertSame(['title', '7'], $entry->mappingFields());
		$this->assertSame('{{ naam }}', $entry->expressionFor('title'));
		$this->assertNull($entry->expressionFor('missing'));
	}

	public function testAnInvalidIdFallsBackToThePosition(): void {
		foreach ([['id' => 'Intake'], ['id' => '-intake'], ['id' => 'in take'], ['id' => 5], [], ['id' => "intake\n"]] as $value) {
			$entry = $this->entry($value, 3);
			$this->assertNull($entry->validId(), json_encode($value));
			$this->assertSame('entry-3', $entry->label());
		}
	}

	public function testANonObjectEntryHasNoFields(): void {
		$entry = $this->entry('intake', 1);

		$this->assertFalse($entry->isObject());
		$this->assertSame('fallback', $entry->field('id', 'fallback'));
		$this->assertSame('', $entry->kindUri());
		$this->assertSame([], $entry->mappingFields());
		$this->assertNull($entry->expressionFor('title'));
		$this->assertSame([], $this->entry(['mapping' => 'x'])->mappingFields());
		$this->assertNull($this->entry(['mapping' => 'x'])->expressionFor('x'));
	}

	private function systemActor(string $app): string {
		$service = (new ReflectionClass(CasePlanService::class))->newInstanceWithoutConstructor();
		$method = (new ReflectionClass(CasePlanService::class))->getMethod('systemActor');
		return $method->invoke($service, $app);
	}

	public function testASystemCallerActsAsItsApp(): void {
		$this->assertSame('system:dossiq', $this->systemActor('dossiq'));
		$this->assertSame('system:open_catalogi2', $this->systemActor('open_catalogi2'));
		$this->assertSame('system:a'.str_repeat('b', 63), $this->systemActor('a'.str_repeat('b', 63)));
	}

	public function testAnythingButAnAppIdIsRefused(): void {
		foreach (["dossiq\n", 'Dossiq', '1app', 'my-app', '', 'a'.str_repeat('b', 64)] as $app) {
			try {
				$this->systemActor($app);
				$this->fail('accepted '.json_encode($app));
			} catch (CaseValidationException $refusal) {
				$this->assertStringContainsString('is not an app id', $refusal->getMessage());
			}
		}
	}
}
