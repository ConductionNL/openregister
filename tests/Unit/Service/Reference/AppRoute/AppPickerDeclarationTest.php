<?php

/**
 * Unit tests for AppPickerDeclaration and its place in the route index.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute;

use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerDeclaration;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteCompiler;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins which Smart Picker entry an app's `references.picker` asks for, and
 * that an invalid block costs the picker entry only, never the routes.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
#[CoversClass(AppPickerDeclaration::class)]
#[CoversClass(AppRouteCompiler::class)]
#[CoversClass(AppRouteIndex::class)]
final class AppPickerDeclarationTest extends TestCase {

	private const UUID = '0b7e3c1a-2f4d-4c5e-9a6b-7c8d9e0f1a2b';

	/**
	 * A pipelinq-like manifest: three routed schemas and a list page.
	 *
	 * @param mixed $references The `references` block, or null for none.
	 *
	 * @return array<string, mixed>
	 */
	private static function pipelinq(mixed $references=null): array {
		$manifest = [
			'deepLinks' => [
				['registerSlug' => 'pipelinq', 'schemaSlug' => 'lead', 'urlTemplate' => '/apps/pipelinq/leads/{uuid}'],
				['registerSlug' => 'pipelinq', 'schemaSlug' => 'client', 'urlTemplate' => '/apps/pipelinq/clients/{uuid}'],
			],
			'pages' => [
				['id' => 'RequestDetail', 'type' => 'detail', 'route' => '/requests/:id', 'config' => ['register' => 'pipelinq', 'schema' => 'request']],
				['id' => 'Leads', 'type' => 'index', 'route' => '/leads', 'config' => ['register' => 'pipelinq', 'schema' => 'lead']],
			],
		];
		if ($references !== null) {
			$manifest['references'] = $references;
		}

		return $manifest;
	}//end pipelinq()

	/**
	 * The declared schemas are searched, each with the register its route binds.
	 *
	 * @return void
	 */
	public function testDeclaredSchemasAreTheTargets(): void {
		$index = AppRouteIndex::fromManifest(appId: 'pipelinq', manifest: self::pipelinq(references: ['picker' => ['schemas' => ['lead', 'client']]]));

		$this->assertNotNull($index->picker);
		$this->assertSame(
			[['register' => 'pipelinq', 'schema' => 'lead'], ['register' => 'pipelinq', 'schema' => 'client']],
			$index->picker->targets
		);
		$this->assertSame(['lead', 'client'], $index->picker->schemaSlugs());
	}//end testDeclaredSchemasAreTheTargets()

	/**
	 * `picker: true` and an object without `schemas` search every deep-linked schema; a detail-only schema and list pages are left out.
	 *
	 * @return void
	 */
	public function testWithoutSchemasEveryRoutedSchemaIsATarget(): void {
		foreach ([true, ['pages' => true]] as $picker) {
			$index = AppRouteIndex::fromManifest(appId: 'pipelinq', manifest: self::pipelinq(references: ['picker' => $picker]));

			$this->assertNotNull($index->picker);
			$this->assertSame(['lead', 'client'], $index->picker->schemaSlugs());
		}
	}//end testWithoutSchemasEveryRoutedSchemaIsATarget()

	/**
	 * A declared schema without a deep link is not searched, because its hits could not link to the app.
	 *
	 * @return void
	 */
	public function testAnUnroutedSchemaIsNotATarget(): void {
		$index = AppRouteIndex::fromManifest(appId: 'pipelinq', manifest: self::pipelinq(references: ['picker' => ['schemas' => ['lead', 'invoice']]]));

		$this->assertSame([['register' => 'pipelinq', 'schema' => 'lead']], $index->picker?->targets);

		$none = AppRouteIndex::fromManifest(appId: 'pipelinq', manifest: self::pipelinq(references: ['picker' => ['schemas' => ['invoice', 'request']]]));
		$this->assertNull($none->picker, 'invoice has no route and request only a detail page');
	}//end testAnUnroutedSchemaIsNotATarget()

	/**
	 * Without the declaration, or with `picker: false`, the app gets no entry and its links still resolve.
	 *
	 * @return void
	 */
	public function testNoEntryWithoutTheDeclaration(): void {
		foreach ([null, ['pages' => true], ['picker' => false]] as $references) {
			$logger = $this->createMock(LoggerInterface::class);
			$logger->expects($this->never())->method('debug');
			$index = (new AppRouteCompiler(appId: 'pipelinq', logger: $logger))->compile(manifest: self::pipelinq(references: $references));

			$this->assertNull($index->picker);
			$this->assertSame(self::UUID, $index->match(path: '/apps/pipelinq/leads/'.self::UUID)?->identifier);
		}
	}//end testNoEntryWithoutTheDeclaration()

	/**
	 * Invalid blocks, one per way to get it wrong.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function invalidBlocks(): array {
		return [
			'picker is a string'          => [['picker' => 'yes']],
			'picker is a number'          => [['picker' => 1]],
			'picker is a list'            => [['picker' => ['lead']]],
			'schemas is a string'         => [['picker' => ['schemas' => 'lead']]],
			'schemas is empty'            => [['picker' => ['schemas' => []]]],
			'schemas holds a non-string'  => [['picker' => ['schemas' => ['lead', 3]]]],
			'schemas holds an empty slug' => [['picker' => ['schemas' => ['']]]],
			'schemas is an object'        => [['picker' => ['schemas' => ['a' => 'lead']]]],
		];
	}//end invalidBlocks()

	/**
	 * An invalid block degrades to no picker entry, logs one debug line, and the object routes still resolve.
	 *
	 * @param mixed $references The invalid `references` block.
	 *
	 * @return void
	 */
	#[DataProvider('invalidBlocks')]
	public function testAnInvalidBlockDegrades(mixed $references): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('references.picker'));

		$index = (new AppRouteCompiler(appId: 'pipelinq', logger: $logger))->compile(manifest: self::pipelinq(references: $references));

		$this->assertNull($index->picker);
		$match = $index->match(path: '/apps/pipelinq/leads/'.self::UUID);
		$this->assertSame(self::UUID, $match?->identifier);
		$this->assertSame('lead', $match?->schemaSlug);
	}//end testAnInvalidBlockDegrades()

	/**
	 * A references block that is not an object is no declaration at all, and the routes still compile.
	 *
	 * @return void
	 */
	public function testAReferencesBlockThatIsNotAnObjectIsIgnored(): void {
		$index = AppRouteIndex::fromManifest(appId: 'pipelinq', manifest: self::pipelinq(references: 'picker'));

		$this->assertNull($index->picker);
		$this->assertNotNull($index->match(path: '/apps/pipelinq/clients/'.self::UUID));
	}//end testAReferencesBlockThatIsNotAnObjectIsIgnored()

	/**
	 * A route whose register comes from the path cannot be searched by slug and is left out.
	 *
	 * @return void
	 */
	public function testAPathBoundRouteIsNotATarget(): void {
		$manifest = [
			'pages'      => [
				['id' => 'Publication', 'type' => 'detail', 'route' => '/publications/:register/:schema/:id', 'config' => []],
			],
			'references' => ['picker' => true],
		];

		$this->assertNull(AppRouteIndex::fromManifest(appId: 'opencatalogi', manifest: $manifest)->picker);
	}//end testAPathBoundRouteIsNotATarget()

	/**
	 * The declaration survives the cache round trip, and an index cached without one reads back without one.
	 *
	 * @return void
	 */
	public function testTheDeclarationSurvivesTheCache(): void {
		$index = AppRouteIndex::fromManifest(appId: 'pipelinq', manifest: self::pipelinq(references: ['picker' => ['schemas' => ['client']]]));

		$cached = AppRouteIndex::fromArray(data: json_decode((string)json_encode($index->toArray()), true));
		$this->assertSame([['register' => 'pipelinq', 'schema' => 'client']], $cached->picker?->targets);

		$legacy = $index->toArray();
		unset($legacy['picker']);
		$this->assertNull(AppRouteIndex::fromArray(data: $legacy)->picker);
	}//end testTheDeclarationSurvivesTheCache()
}//end class
