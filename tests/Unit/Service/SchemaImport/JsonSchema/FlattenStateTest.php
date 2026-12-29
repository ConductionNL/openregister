<?php

/**
 * FlattenStateTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\JsonSchema;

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
 * The state of one allOf flattening: its scope, its depth and the notices it collects, and how the mapper uses it.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class FlattenStateTest extends TestCase {

	private const LEFT_OUT = 'an allOf member could not be merged and was left out';

	/**
	 * A fresh state holds its scope and starts at depth 0 without notices.
	 *
	 * @return void
	 */
	public function testAFreshStateHoldsItsScopeAndStartsEmpty(): void {
		$scope = ['$defs' => ['base' => ['properties' => ['id' => ['type' => 'string']]]]];
		$state = new FlattenState(scope: $scope);

		$this->assertSame($scope, $state->scope);
		$this->assertSame(0, $state->depth);
		$this->assertSame([], $state->warnings);

		$state->depth++;
		$state->warnings[] = ['path' => '', 'message' => 'noted'];
		$this->assertSame(1, $state->depth);
		$this->assertCount(1, $state->warnings);
	}//end testAFreshStateHoldsItsScopeAndStartsEmpty()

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
