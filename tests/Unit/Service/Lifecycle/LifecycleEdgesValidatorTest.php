<?php

/**
 * The save-time shape check of a lifecycle `edges` block.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Refusals and acceptance of LifecycleEdgesValidator.
 */
class LifecycleEdgesValidatorTest extends TestCase {

	/**
	 * A well-formed edges block, dossiq's workflowTemplate as the definition.
	 *
	 * @var array<string, mixed>
	 */
	private const EDGES = [
		'schema' => 'workflowTemplate',
		'match' => ['caseType' => 'caseType'],
		'where' => ['lifecycleStatus' => 'published', 'isActive' => true],
		'list' => 'transitions',
		'keys' => ['from' => 'fromStatus', 'to' => 'toStatus'],
	];

	/**
	 * The error codes of an annotation.
	 *
	 * @param array<string, mixed> $annotation The annotation.
	 *
	 * @return list<string>
	 */
	private function codes(array $annotation): array {
		return array_column((new LifecycleEdgesValidator())->validate(annotation: $annotation), 'code');
	}

	/**
	 * A well-formed block is accepted.
	 */
	public function testWellFormedBlockIsAccepted(): void {
		$this->assertSame([], $this->codes(annotation: ['field' => 'status', 'edges' => self::EDGES]));
	}

	/**
	 * A missing or empty required key is refused by name.
	 *
	 * @param string $key The key to drop.
	 */
	#[DataProvider('requiredKeys')]
	public function testMissingRequiredKeyIsRefusedByName(string $key): void {
		$edges = self::EDGES;
		unset($edges[$key]);
		$errors = (new LifecycleEdgesValidator())->validate(annotation: ['field' => 'status', 'edges' => $edges]);

		$this->assertSame(['lifecycle-edges-missing-key'], array_column($errors, 'code'));
		$this->assertStringContainsString('"'.$key.'"', $errors[0]['message']);
	}

	/**
	 * The required keys.
	 *
	 * @return array<string, array{string}>
	 */
	public static function requiredKeys(): array {
		return ['schema' => ['schema'], 'match' => ['match'], 'list' => ['list']];
	}

	/**
	 * Edges beside another mode is refused.
	 *
	 * @param string $rival The other mode key.
	 * @param mixed  $value Its value.
	 */
	#[DataProvider('rivals')]
	public function testEdgesBesideAnotherModeIsRefused(string $rival, mixed $value): void {
		$annotation = ['field' => 'status', 'edges' => self::EDGES, $rival => $value];

		$this->assertSame(['lifecycle-edges-mode-conflict'], $this->codes(annotation: $annotation));
	}

	/**
	 * The rival modes.
	 *
	 * @return array<string, array{string, mixed}>
	 */
	public static function rivals(): array {
		return [
			'transitions' => ['transitions', ['start' => ['from' => 'a', 'to' => 'b']]],
			'graph' => ['graph', ['schema' => 's']],
			'provider' => ['provider', 'dossiq.status'],
		];
	}

	/**
	 * An empty rival does not count as a second mode.
	 */
	public function testEmptyTransitionsMapIsNoConflict(): void {
		$this->assertSame([], $this->codes(annotation: ['field' => 'status', 'edges' => self::EDGES, 'transitions' => []]));
	}

	/**
	 * Malformed maps and keys are refused.
	 *
	 * @param string $key   The key to replace.
	 * @param mixed  $value The malformed value.
	 */
	#[DataProvider('malformed')]
	public function testMalformedValueIsRefused(string $key, mixed $value): void {
		$edges = self::EDGES;
		$edges[$key] = $value;

		$this->assertSame(['lifecycle-edges-malformed'], $this->codes(annotation: ['field' => 'status', 'edges' => $edges]));
	}

	/**
	 * Malformed values per key.
	 *
	 * @return array<string, array{string, mixed}>
	 */
	public static function malformed(): array {
		return [
			'match as list' => ['match', ['caseType']],
			'match with a number' => ['match', ['caseType' => 3]],
			'where with an array' => ['where', ['lifecycleStatus' => ['published']]],
			'matchIfEmpty as list' => ['matchIfEmpty', ['standaard']],
			'matchIfEmpty with an array' => ['matchIfEmpty', ['variant' => ['standaard']]],
			'schema as number' => ['schema', 12],
			'list as array' => ['list', ['transitions']],
			'keys with an unknown key' => ['keys', ['from' => 'fromStatus', 'colour' => 'c']],
			'keys with an empty name' => ['keys', ['from' => '']],
			'pin as number' => ['pin', 3],
			'pin empty' => ['pin', ''],
			'defaults as list' => ['defaults', ['dossiq.guard']],
			'defaults for an unknown key' => ['defaults', ['from' => 'a']],
			'defaults requires empty' => ['defaults', ['requires' => '']],
			'defaults actions as object' => ['defaults', ['actions' => ['action' => 'notify']]],
		];
	}

	/**
	 * A pin and defaults that fill known keys are accepted.
	 */
	public function testPinAndDefaultsAreAccepted(): void {
		$edges = self::EDGES + ['pin' => 'workflowTemplate', 'matchIfEmpty' => ['variant' => 'standaard'], 'defaults' => ['requires' => 'app.guard', 'actions' => [['action' => 'app.effects']], 'authorization' => ['staff']]];

		$this->assertSame([], $this->codes(annotation: ['field' => 'status', 'edges' => $edges]));
	}

	/**
	 * An edges value that is not an object is refused.
	 */
	public function testEdgesThatIsNotAnObjectIsRefused(): void {
		$this->assertSame(['lifecycle-edges-malformed'], $this->codes(annotation: ['field' => 'status', 'edges' => 'workflowTemplate']));
	}
}
