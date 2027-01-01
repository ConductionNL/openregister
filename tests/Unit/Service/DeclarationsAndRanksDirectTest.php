<?php

/**
 * Declaration checks, ranks and remaps that only their callers reached, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Service\Capability\ToolReachResolver;
use OCA\OpenRegister\Service\Organisation\PromotionRemap;
use OCA\OpenRegister\Service\RedactionPolicy\DetectionPatternValidator;
use OCA\OpenRegister\Service\Schemas\ErrorMessagesDeclaration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * DetectionPatternValidator::compiled, ErrorMessagesDeclaration::assert, ToolReachResolver::rank and PromotionRemap::apply.
 *
 * @spec openspec/specs/schema-validation-messages/spec.md
 */
class DeclarationsAndRanksDirectTest extends TestCase {
	public function testACompiledPatternMatchesAsAUnicodeRegexWithoutEscapingSlashes(): void {
		$compiled = (new DetectionPatternValidator())->compiled('\d{4} ?[A-Z]{2}/x');

		$this->assertSame("\x01".'\d{4} ?[A-Z]{2}/x'."\x01u", $compiled);
		$this->assertSame(1, preg_match($compiled, 'Postcode 1234 AB/x'));
		$this->assertSame(1, preg_match((new DetectionPatternValidator())->compiled('^é+$'), 'éé'));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function acceptedDeclarations(): array {
		return [
			'no messages'                   => [['type' => 'string']],
			'empty map'                     => [['x-error-messages' => []]],
			'a plain message'               => [['x-error-messages' => ['required' => 'Vul je naam in.']]],
			'translated messages'           => [['x-error-messages' => ['pattern' => ['nl' => 'Ongeldig.', 'en-GB' => 'Invalid.']]]],
			'every keyword'                 => [['x-error-messages' => array_fill_keys(ErrorMessagesDeclaration::keywords(), 'Nee.')]],
		];
	}

	/**
	 * @param array<string, mixed> $property
	 */
	#[DataProvider('acceptedDeclarations')]
	public function testAWellFormedDeclarationPasses(array $property): void {
		ErrorMessagesDeclaration::assert($property, 'properties.name');
		$this->addToAssertionCount(1);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedDeclarations(): array {
		return [
			'not a map'            => [['x-error-messages' => 'Nee.'], "'x-error-messages' at 'p' must be an object keyed by validation keyword"],
			'declared as null'     => [['x-error-messages' => null], "'x-error-messages' at 'p' must be an object keyed by validation keyword"],
			'declared as false'    => [['x-error-messages' => false], "'x-error-messages' at 'p' must be an object keyed by validation keyword"],
			'a list'               => [['x-error-messages' => ['Nee.']], "'x-error-messages' at 'p' must be an object keyed by validation keyword"],
			'unknown keyword'      => [['x-error-messages' => ['tooLong' => 'Nee.']], "'x-error-messages' at 'p' names 'tooLong', which is not a validation keyword"],
			'blank message'        => [['x-error-messages' => ['type' => '  ']], "'x-error-messages.type' at 'p' must be a non-empty string or a map from language tags to strings"],
			'empty translations'   => [['x-error-messages' => ['type' => []]], "'x-error-messages.type' at 'p' must be a non-empty string"],
			'listed translations'  => [['x-error-messages' => ['type' => ['Nee.']]], "'x-error-messages.type' at 'p' must be a non-empty string"],
			'a number'             => [['x-error-messages' => ['type' => 3]], "'x-error-messages.type' at 'p' must be a non-empty string"],
			'bad language tag'     => [['x-error-messages' => ['type' => ['dutch!' => 'Nee.']]], "uses 'dutch!', which is not a valid BCP-47 language tag"],
			'blank translation'    => [['x-error-messages' => ['type' => ['nl' => ' ']]], "must have a non-empty string for 'nl'"],
		];
	}

	/**
	 * @param array<string, mixed> $property
	 */
	#[DataProvider('refusedDeclarations')]
	public function testAMalformedDeclarationIsRefusedNamingWhere(array $property, string $message): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage($message);

		ErrorMessagesDeclaration::assert($property, 'p');
	}

	public function testReachRanksFollowTheOrderAndAnUnknownReachRanksBelowAll(): void {
		$this->assertSame([0, 1, 2, 3], array_map(static fn (string $reach): int => ToolReachResolver::rank($reach), ToolReachResolver::ORDER));
		$this->assertSame(['self', 'user', 'instance'], array_slice(ToolReachResolver::ORDER, 0, 3));
		$this->assertSame(-1, ToolReachResolver::rank('galaxy'));
		$this->assertSame(-1, ToolReachResolver::rank('Self'));
		$this->assertSame(-1, ToolReachResolver::rank(''));
	}

	public function testARemapReplacesKnownUuidsAtAnyDepthAndLeavesTheRest(): void {
		$remap = new PromotionRemap('org-new', ['u-old' => 'u-new', 'v-old' => 'v-new']);

		$this->assertSame('u-new', $remap->apply('u-old'));
		$this->assertSame('w-other', $remap->apply('w-other'));
		$this->assertSame(
			['owner' => 'u-new', 'members' => ['v-new', 'w-other', ['deep' => 'u-new']], 'count' => 2, 'flag' => true, 'none' => null],
			$remap->apply(['owner' => 'u-old', 'members' => ['v-old', 'w-other', ['deep' => 'u-old']], 'count' => 2, 'flag' => true, 'none' => null])
		);
		$this->assertSame(7, $remap->apply(7));
		$this->assertSame([], $remap->apply([]));
	}
}
