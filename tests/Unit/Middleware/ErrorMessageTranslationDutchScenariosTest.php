<?php

/**
 * The i18n-backend-messages Dutch refusal scenarios, run against the shipped nl catalogue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each scenario's refusal, sent through the middleware with the real `l10n/nl.json`, reads the spec's Dutch sentence.
 *
 */
#[CoversClass(\OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware::class)]
class ErrorMessageTranslationDutchScenariosTest extends TestCase {

	/**
	 * The middleware with an IL10N that answers from the shipped Dutch backend catalogue.
	 *
	 * @return ErrorMessageTranslationMiddleware
	 */
	private function dutch(): ErrorMessageTranslationMiddleware {
		$translations = json_decode((string)file_get_contents(__DIR__.'/../../../l10n/nl.json'), true)['translations'];
		$l10n         = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []) use ($translations): string {
				$translated = ($translations[$text] ?? $text);
				if (is_array($translated) === true) {
					$translated = $text;
				}

				return vsprintf($translated, $parameters);
			}
		);

		return new ErrorMessageTranslationMiddleware(l10n: $l10n);
	}//end dutch()

	/**
	 * The scenarios: the refusal, its status and the Dutch sentence the caller reads.
	 *
	 * @return array<string, array{0: string, 1: int, 2: string}>
	 */
	public static function scenarios(): array {
		return [
			'a Dutch user opens a Deck card link that is gone' => ['Deck card not found', 404, 'Deck-kaart niet gevonden'],
			'a Dutch user links a Talk room that is already linked' => [
				'Room already linked to this object',
				409,
				'Gesprek is al aan dit object gekoppeld',
			],
			'a Dutch user links a bookmark without a URL' => ['URL is required', 400, 'URL is verplicht'],
			'a Dutch user links a Flow operation without being an administrator' => [
				'Only administrators can link Flow operations',
				403,
				'Alleen beheerders kunnen Flow-bewerkingen koppelen',
			],
			'a Dutch caller without a session asks for an admin list' => ['Authentication required', 401, 'Aanmelden is vereist'],
			'a Dutch user answers a flow step assigned to someone else' => [
				'This step is assigned to someone else.',
				403,
				'Deze stap is aan iemand anders toegewezen.',
			],
			'a Dutch user dismisses a duplicate pair without the right group' => [
				'You are not in a group this schema allows to dismiss duplicate pairs.',
				403,
				'Je zit niet in een groep die dit schema toestaat om dubbele paren af te wijzen.',
			],
			'a Dutch user without edit rights changes an object\'s contacts' => [
				'You may not change this object, so you cannot change its contacts.',
				403,
				'Je mag dit object niet wijzigen, dus je kunt de contacten ervan niet wijzigen.',
			],
		];
	}//end scenarios()

	/**
	 * The refusal's `error` reads the Dutch sentence and the status is kept.
	 *
	 * @param string $refusal The English refusal the controller answers.
	 * @param int    $status  The refusal's status.
	 * @param string $dutch   The sentence a Dutch caller reads.
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-user-opens-a-deck-card-link-that-is-gone
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-user-links-a-talk-room-that-is-already-linked
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-user-links-a-bookmark-without-a-url
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-user-links-a-flow-operation-without-being-an-administrator
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-caller-without-a-session-asks-for-an-admin-list
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-user-answers-a-flow-step-assigned-to-someone-else
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-user-dismisses-a-duplicate-pair-without-the-right-group
	 * @spec openspec/specs/i18n-backend-messages/spec.md#scenario-a-dutch-user-without-edit-rights-changes-an-objects-contacts
	 *
	 * @return void
	 */
	#[DataProvider('scenarios')]
	public function testTheRefusalReadsDutch(string $refusal, int $status, string $dutch): void {
		$out = $this->dutch()->afterController(null, 'any', new JSONResponse(['error' => $refusal], $status));

		$this->assertSame(['error' => $dutch], $out->getData());
		$this->assertSame($status, $out->getStatus());
	}//end testTheRefusalReadsDutch()
}//end class
