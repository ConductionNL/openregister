<?php

/**
 * A schema whose block names an app-declared verb hydrates; an unknown verb still does not.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\AppDeclaredVerbs;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class AppDeclaredVerbsOnHydrateTest extends TestCase {

	protected function tearDown(): void {
		(new AppDeclaredVerbs())->useSource(null);
		parent::tearDown();
	}

	/**
	 * A case schema as dossiq ships it: `handle` for the assignee.
	 *
	 * @return array<string, mixed>
	 */
	private function caseSchema(string $verb): array {
		return [
			'slug'          => 'case',
			'title'         => 'Case',
			'authorization' => [
				$verb => [['group' => 'authenticated', 'match' => ['assignee' => '$userId']]],
			],
		];
	}

	public function testAVerbAnAppDeclaresHydrates(): void {
		(new AppDeclaredVerbs())->useSource(static fn (): array => ['read', 'handle']);

		$schema = CheckedSchema::settled((new Schema())->hydrate(object: $this->caseSchema(verb: 'handle')));

		self::assertArrayHasKey('handle', $schema->getAuthorization());
	}

	public function testAVerbNobodyDeclaresIsStillRefused(): void {
		(new AppDeclaredVerbs())->useSource(static fn (): array => ['handle']);

		$this->expectExceptionMessage("Invalid authorization action 'hnadle'");
		CheckedSchema::settled((new Schema())->hydrate(object: $this->caseSchema(verb: 'hnadle')));
	}

	public function testWithoutASourceTheVocabularyStaysClosed(): void {
		$this->expectExceptionMessage("Invalid authorization action 'handle'");
		CheckedSchema::settled((new Schema())->hydrate(object: $this->caseSchema(verb: 'handle')));
	}

	public function testAFailingSourceClosesTheVocabulary(): void {
		(new AppDeclaredVerbs())->useSource(static fn (): array => throw new RuntimeException('dispatcher down'));

		self::assertSame([], (new AppDeclaredVerbs())->names());
		$this->expectExceptionMessage("Invalid authorization action 'handle'");
		CheckedSchema::settled((new Schema())->hydrate(object: $this->caseSchema(verb: 'handle')));
	}
}
