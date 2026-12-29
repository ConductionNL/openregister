<?php

/**
 * ProvidedTextBodyTest: the body of `PUT /api/files/{fileId}/text` becomes a request, or is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Files\Controller\Support\ProvidedTextBody;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every refusal names its field; a valid body keeps the text, the words, the types and the policy context.
 */
#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextBody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\ProvidedTextRequest::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextBody::class)]
class ProvidedTextBodyTest extends TestCase {

	/**
	 * A full body becomes a request carrying every part, with the types as a list.
	 *
	 * @return void
	 */
	public function testAValidBodyBecomesARequest(): void {
		$words   = [['text' => 'Joep', 'page' => 1, 'box' => [0, 0, 10, 10]]];
		$request = (new ProvidedTextBody(policyContext: ['policy' => 'strict']))->toRequest(
			fileId: 7,
			params: ['text' => 'Joep woont hier', 'words' => $words, 'entityTypes' => ['a' => 'PERSON', 'b' => 'EMAIL']]
		);

		self::assertSame(7, $request->fileId);
		self::assertSame('Joep woont hier', $request->text);
		self::assertSame($words, $request->words);
		self::assertSame(['PERSON', 'EMAIL'], $request->entityTypes);
		self::assertSame(['policy' => 'strict'], $request->policyContext);
	}

	/**
	 * Without words and types, both stay null: every entity type is detected.
	 *
	 * @return void
	 */
	public function testWordsAndTypesAreOptional(): void {
		$request = (new ProvidedTextBody())->toRequest(fileId: 1, params: ['text' => 'x']);

		self::assertNull($request->words);
		self::assertNull($request->entityTypes);
		self::assertSame([], $request->policyContext);
	}

	/**
	 * The text at exactly the limit is accepted.
	 *
	 * @return void
	 */
	public function testTextAtTheLimitIsAccepted(): void {
		$text = str_repeat('a', ProvidedTextBody::MAX_TEXT_BYTES);

		self::assertSame($text, (new ProvidedTextBody())->toRequest(fileId: 1, params: ['text' => $text])->text);
	}

	/**
	 * Bodies that are refused, with the start of the message that names the field.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedBodies(): array {
		return [
			'no text'              => [[], 'text is required'],
			'text not a string'    => [['text' => 12], 'text is required'],
			'only whitespace'      => [['text' => "  \n\t"], 'text is required'],
			'text too long'        => [['text' => str_repeat('a', ProvidedTextBody::MAX_TEXT_BYTES + 1)], 'text may hold at most 10485760 bytes'],
			'words not a list'     => [['text' => 'x', 'words' => 'Joep'], 'words must be a list'],
			'types not a list'     => [['text' => 'x', 'entityTypes' => 'PERSON'], 'entityTypes must be a list'],
			'a type not a string'  => [['text' => 'x', 'entityTypes' => ['PERSON', 3]], 'entityTypes must be a list'],
			'an empty type name'   => [['text' => 'x', 'entityTypes' => ['PERSON', '']], 'entityTypes must be a list'],
		];
	}

	/**
	 * A body that breaks a rule is refused with a message that names the field.
	 *
	 * @param array<string, mixed> $params  The body.
	 * @param string               $message The start of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedBodies')]
	public function testAnInvalidBodyIsRefused(array $params, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new ProvidedTextBody())->toRequest(fileId: 1, params: $params);
	}
}
