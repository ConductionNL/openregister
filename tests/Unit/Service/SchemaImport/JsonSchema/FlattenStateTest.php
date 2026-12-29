<?php

/**
 * Tests for the state of one allOf flattening.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

use Error;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\FlattenState;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\SchemaDocumentMapper;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use PHPUnit\Framework\TestCase;

/**
 * A fresh state starts at depth zero with no notices and keeps the whole document as its scope, and the
 * mapper uses it to flatten allOf members.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class FlattenStateTest extends TestCase {
	private const LEFT_OUT = 'an allOf member could not be merged and was left out';

	/**
	 * A new state has depth 0 and no warnings.
	 *
	 * @return void
	 */
	public function testANewStateStartsAtDepthZeroWithoutWarnings(): void {
		$state = new FlattenState(scope: ['definitions' => ['A' => ['type' => 'object']]]);

		$this->assertSame(0, $state->depth);
		$this->assertSame([], $state->warnings);
	}//end testANewStateStartsAtDepthZeroWithoutWarnings()

	/**
	 * The scope is the document it was given, unchanged.
	 *
	 * @return void
	 */
	public function testTheScopeIsTheWholeDocument(): void {
		$document = ['$defs' => ['Base' => ['properties' => ['id' => ['type' => 'string']]]]];

		$this->assertSame($document, (new FlattenState(scope: $document))->scope);
	}//end testTheScopeIsTheWholeDocument()

	/**
	 * Depth and warnings can be changed while flattening, and two states do not share them.
	 *
	 * @return void
	 */
	public function testDepthAndWarningsAreOwnedByEachState(): void {
		$first  = new FlattenState(scope: []);
		$second = new FlattenState(scope: []);

		$first->depth++;
		$first->warnings[] = 'not mapped: if';

		$this->assertSame(1, $first->depth);
		$this->assertSame(['not mapped: if'], $first->warnings);
		$this->assertSame(0, $second->depth);
		$this->assertSame([], $second->warnings);
	}//end testDepthAndWarningsAreOwnedByEachState()

	/**
	 * The scope cannot be replaced once the state exists.
	 *
	 * @return void
	 */
	public function testTheScopeCannotBeReplaced(): void {
		$state = new FlattenState(scope: ['a' => 1]);

		$this->expectException(Error::class);
		$state->scope = ['b' => 2];
	}//end testTheScopeCannotBeReplaced()

	/**
	 * Inline and local `$ref` allOf members merge: the document's own properties first, the members' required names first.
	 *
	 * @return void
	 */
	public function testLocalAndInlineMembersAreMerged(): void {
		$result = $this->map(
			document: [
				'$defs' => ['base' => ['properties' => ['id' => ['type' => 'string']], 'required' => ['id']]],
				'properties' => ['title' => ['type' => 'string']],
				'required' => ['title'],
				'allOf' => [
					['$ref' => '#/$defs/base'],
					['properties' => ['size' => ['type' => 'integer'], 'title' => ['type' => 'integer']]],
				],
			]
		);

		$this->assertSame(['title', 'id', 'size'], array_keys($result->properties));
		$this->assertSame('string', $result->properties['title']['type']);
		$this->assertTrue($result->properties['id']['required']);
		$this->assertTrue($result->properties['title']['required']);
		$this->assertArrayNotHasKey('required', $result->properties['size']);
		$this->assertSame([], $result->warnings);
	}//end testLocalAndInlineMembersAreMerged()

	/**
	 * A member that is not local, or a local `$ref` that points nowhere, is left out with one notice each.
	 *
	 * @return void
	 */
	public function testAnUnreachableMemberIsLeftOutWithANotice(): void {
		$result = $this->map(
			document: [
				'properties' => ['title' => ['type' => 'string']],
				'allOf' => [
					['$ref' => 'https://example.org/other.json'],
					['$ref' => '#/$defs/missing'],
				],
			]
		);

		$this->assertSame(['title'], array_keys($result->properties));
		$this->assertSame(
			[
				['path' => '', 'message' => self::LEFT_OUT],
				['path' => '', 'message' => self::LEFT_OUT],
			],
			$result->warnings
		);
	}//end testAnUnreachableMemberIsLeftOutWithANotice()

	/**
	 * A member that refers to itself stops at the depth limit with a notice instead of recursing forever.
	 *
	 * @return void
	 */
	public function testASelfReferringMemberStopsAtTheDepthLimit(): void {
		$result = $this->map(
			document: [
				'$defs' => ['loop' => ['properties' => ['name' => ['type' => 'string']], 'allOf' => [['$ref' => '#/$defs/loop']]]],
				'allOf' => [['$ref' => '#/$defs/loop']],
			]
		);

		$this->assertSame(['name'], array_keys($result->properties));
		$this->assertSame([['path' => '', 'message' => self::LEFT_OUT]], $result->warnings);
	}//end testASelfReferringMemberStopsAtTheDepthLimit()

	/**
	 * `oneOf` and `anyOf` are not mapped: each present keyword adds one notice.
	 *
	 * @return void
	 */
	public function testOneOfAndAnyOfAreNotedAsNotMapped(): void {
		$result = $this->map(
			document: [
				'properties' => ['title' => ['type' => 'string']],
				'oneOf' => [['required' => ['title']]],
				'anyOf' => [['required' => ['title']]],
			]
		);

		$this->assertSame(
			[
				['path' => '', 'message' => 'oneOf is not mapped; choose the variant after importing'],
				['path' => '', 'message' => 'anyOf is not mapped; choose the variant after importing'],
			],
			$result->warnings
		);
	}//end testOneOfAndAnyOfAreNotedAsNotMapped()

	/**
	 * Map one document with a mapper that binds nothing and fetches nothing.
	 *
	 * @param array<string, mixed> $document The JSON Schema document.
	 *
	 * @return RefResolution
	 */
	private function map(array $document): RefResolution {
		$bound  = new class () implements BoundSchemaLookup {
			public function slugForUpstreamUrl(string $url): ?string {
				return null;
			}
		};
		$guard  = new FetchUrlGuard(static function (string $url): void {
		});
		$mapper = new SchemaDocumentMapper(new RefResolver(new RefUrl(), new RefHostPolicy($guard)), $bound);

		return $mapper->map(provider: $this->provider(), source: new RefDocument(document: $document, fetchUrl: 'https://example.org/schema.json'));
	}//end map()

	/**
	 * A preset provider to map against.
	 *
	 * @return SchemaProvider
	 */
	private function provider(): SchemaProvider {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);

		return $provider;
	}//end provider()
}//end class
