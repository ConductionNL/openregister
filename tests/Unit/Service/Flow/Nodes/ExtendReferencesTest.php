<?php

/**
 * Extending the references of flow items into the objects they name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ExtendObjectRead;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceScope;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendReferences;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ExtendReferences
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Service\Flow\FieldAssignment
 * @uses \OCA\OpenRegister\Service\Flow\FlowFieldPath
 * @uses \OCA\OpenRegister\Service\Flow\FlowItemOptions
 * @uses \OCA\OpenRegister\Service\Flow\FlowItemShape
 * @uses \OCA\OpenRegister\Service\Flow\FlowItems
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ExtendReferenceScope
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 */
final class ExtendReferencesTest extends TestCase {

	/**
	 * The extender over a reader that serves the given objects by identifier.
	 *
	 * @param array<string,array<string,mixed>> $objects The objects by identifier; others fail.
	 *
	 * @return ExtendReferences
	 */
	private function extender(array $objects): ExtendReferences {
		$reads = $this->createMock(ExtendObjectRead::class);
		$reads->method('readAs')->willReturnCallback(
			static function (IUser $owner, string $identifier) use ($objects): object {
				if (isset($objects[$identifier]) === false) {
					throw new \RuntimeException('Object not found');
				}

				return new class($objects[$identifier]) {
					/**
					 * Hold the data.
					 *
					 * @param array $data The data.
					 */
					public function __construct(private readonly array $data) {
					}

					/**
					 * The data.
					 *
					 * @return array
					 */
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new ExtendReferences(
			presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class)),
			reads: $reads
		);
	}//end extender()

	/**
	 * Run the extender over one item's json.
	 *
	 * @param ExtendReferences $extender   The extender.
	 * @param array            $json       The item's json.
	 * @param array<int,string> $properties The fields to extend.
	 *
	 * @return array The extended json.
	 */
	private function extendJson(ExtendReferences $extender, array $json, array $properties): array {
		$scope = new ExtendReferenceScope(properties: $properties, owner: $this->createMock(IUser::class));
		$out   = $extender->extendItems(items: [['json' => $json, 'binary' => []]], scope: $scope);

		return $out[0]['json'];
	}//end run()

	/**
	 * A single reference and a list of references are each replaced by the object read; a URL is cut to its last segment.
	 *
	 * @return void
	 */
	public function testSingleListAndUrlReferencesAreReplacedByTheirObjects(): void {
		$json = $this->extendJson(
			$this->extender(['u1' => ['name' => 'One'], '7' => ['name' => 'Seven']]),
			['owner' => 'u1', 'team' => [' u1 ', 7], 'link' => 'https://example.com/api/objects/u1/'],
			['owner', 'team', 'link']
		);

		$this->assertSame(['name' => 'One'], $json['owner']);
		$this->assertSame([['name' => 'One'], ['name' => 'Seven']], $json['team']);
		$this->assertSame(['name' => 'One'], $json['link']);
	}//end testSingleListAndUrlReferencesAreReplacedByTheirObjects()

	/**
	 * Values that are not references, and lists with one entry that is not, are left as they are.
	 *
	 * @return void
	 */
	public function testNonReferencesAreLeftAlone(): void {
		$original = ['a' => '  ', 'b' => [], 'c' => ['x', ['nested']], 'd' => ['k' => 'v'], 'e' => true, 'f' => null];
		$json     = $this->extendJson($this->extender(['x' => ['name' => 'X']]), $original, ['a', 'b', 'c', 'd', 'e', 'f', 'missing']);

		$this->assertSame($original, $json);
	}//end testNonReferencesAreLeftAlone()

	/**
	 * A reference that cannot be read stops the step with the object and the field named.
	 *
	 * @return void
	 */
	public function testAnUnreadableReferenceNamesTheObjectAndTheField(): void {
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('The extend-references step could not read object "zz" in field "owner": Object not found');

		$this->extendJson($this->extender([]), ['owner' => 'zz'], ['owner']);
	}//end testAnUnreadableReferenceNamesTheObjectAndTheField()

	/**
	 * Binary parts are kept and each output item points back at its input position.
	 *
	 * @return void
	 */
	public function testBinaryPartsAndTheSourceIndexAreKept(): void {
		$scope = new ExtendReferenceScope(properties: [], owner: $this->createMock(IUser::class));
		$out   = $this->extender([])->extendItems(
			items: [['json' => ['a' => 1], 'binary' => ['f' => 'x']], ['json' => ['b' => 2]]],
			scope: $scope
		);

		$this->assertCount(2, $out);
		$this->assertSame(['f' => 'x'], $out[0]['binary']);
		$this->assertSame(['b' => 2], $out[1]['json']);
	}//end testBinaryPartsAndTheSourceIndexAreKept()
}//end class
