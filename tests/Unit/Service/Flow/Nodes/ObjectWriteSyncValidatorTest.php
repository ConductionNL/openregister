<?php

/**
 * ObjectWriteSyncValidator: an object-write step's sync options are refused when malformed or out of scope.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteNode;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSync;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSyncValidator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-keeps-fields-the-target-owns-on-update-req-fesr-010
 */
class ObjectWriteSyncValidatorTest extends TestCase {

	private ObjectWriteSyncValidator $validator;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));
		$this->validator = new ObjectWriteSyncValidator($l10n);
	}

	public function testAFullValidUpsertConfigPasses(): void {
		$this->validator->validate([
			'keep'         => ['fields' => ['notes'], 'tagPrefixes' => ['local:'], 'propertiesByName' => ['path' => 'props', 'names' => ['x']], 'unmapped' => true],
			'compare'      => ObjectWriteSync::COMPARES[1],
			'lifecycle'    => ObjectWriteSync::LIFECYCLES[1],
			'inputs'       => ['reason' => 'sync'],
			'itemOutcomes' => true,
		], ObjectWriteNode::OP_UPSERT);
		$this->validator->validate(['inputs' => []], ObjectWriteNode::OP_UPDATE);
		$this->validator->validate(['bulk' => true], ObjectWriteNode::OP_DELETE);
		$this->addToAssertionCount(3);
	}

	/**
	 * @return array<string, array{array<string, mixed>, string, string}>
	 */
	public static function refused(): array {
		$keep = '"keep" must be an object';
		return [
			'keep not an object'          => [['keep' => 'notes'], ObjectWriteNode::OP_UPDATE, $keep],
			'keep fields not a list'      => [['keep' => ['fields' => ['a' => 'b']]], ObjectWriteNode::OP_UPDATE, $keep],
			'keep tag prefixes text'      => [['keep' => ['tagPrefixes' => 'x']], ObjectWriteNode::OP_UPDATE, $keep],
			'keep names not a list'       => [['keep' => ['propertiesByName' => ['names' => 'x']]], ObjectWriteNode::OP_UPDATE, $keep],
			'keep by name not an object'  => [['keep' => ['propertiesByName' => 'x']], ObjectWriteNode::OP_UPDATE, $keep],
			'keep path not text'          => [['keep' => ['propertiesByName' => ['path' => 3]]], ObjectWriteNode::OP_UPDATE, $keep],
			'keep unmapped not a boolean' => [['keep' => ['unmapped' => 'yes']], ObjectWriteNode::OP_UPDATE, $keep],
			'inputs a list'               => [['inputs' => ['a']], ObjectWriteNode::OP_UPDATE, '"inputs" must be an object'],
			'inputs text'                 => [['inputs' => 'a'], ObjectWriteNode::OP_UPDATE, '"inputs" must be an object'],
			'unknown compare'             => [['compare' => 'deep'], ObjectWriteNode::OP_UPDATE, '"compare" must be one of: '],
			'unknown lifecycle'           => [['lifecycle' => 'skip'], ObjectWriteNode::OP_UPDATE, '"lifecycle" must be one of: '],
			'item outcomes as text'       => [['itemOutcomes' => 'true'], ObjectWriteNode::OP_UPDATE, '"itemOutcomes" must be true or false'],
			'shaping a delete'            => [['compare' => ObjectWriteSync::COMPARES[0]], ObjectWriteNode::OP_DELETE, 'have no meaning for a delete step'],
			'shaping in bulk'             => [['keep' => [], 'bulk' => true], ObjectWriteNode::OP_UPSERT, 'are not available in bulk mode'],
		];
	}

	/**
	 * @param array<string, mixed> $config
	 */
	#[DataProvider('refused')]
	public function testAMalformedOrOutOfScopeOptionIsRefused(array $config, string $operation, string $message): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage($message);

		$this->validator->validate($config, $operation);
	}
}
