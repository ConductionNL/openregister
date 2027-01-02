<?php

/**
 * SearchQueryHandler: the field terms of `_search` become property filters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandlerServices;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchQueryLensServices;
use OCA\OpenRegister\Service\Object\SearchQueryTermServices;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\Object\SearchReferenceResolver;
use OCA\OpenRegister\Kernel\Contracts\Core\LanguageServiceInterface;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * REQ-SQF-005 through the query builder every listing uses.
 */
final class SearchQueryHandlerFieldTermsTest extends TestCase {

	/**
	 * `behandelaar:me` for a Dutch reader filters `assignee` on the caller and leaves the words.
	 *
	 * @return void
	 */
	public function testADutchFieldTermBecomesAFilterOnTheCaller(): void {
		$query = $this->handler(language: 'nl', uid: 'jan')->buildSearchQuery(['_search' => 'behandelaar:me dakkapel'], 5, 11);

		$this->assertSame('jan', ($query['assignee'] ?? null));
		$this->assertSame('dakkapel', ($query['_search'] ?? null));
	}//end testADutchFieldTermBecomesAFilterOnTheCaller()

	/**
	 * `_lang` names the language over the caller's own, and a search of only field terms has no `_search` left.
	 *
	 * @return void
	 */
	public function testLangParameterWinsAndAnEmptyRemainderIsDropped(): void {
		$query = $this->handler(language: 'en', uid: 'jan')->buildSearchQuery(['_search' => 'behandelaar:piet', '_lang' => 'nl'], 5, 11);

		$this->assertSame('piet', ($query['assignee'] ?? null));
		$this->assertArrayNotHasKey('_search', $query);
	}//end testLangParameterWinsAndAnEmptyRemainderIsDropped()

	/**
	 * The language the request asked for (Accept-Language) names the field over the account's own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-query-resolves-field-names-through-the-propertys-own-label-req-sqf-005
	 */
	public function testTheRequestedLanguageWinsOverTheAccountLanguage(): void {
		$query = $this->handler(language: 'en', uid: 'jan', requested: ['nl', 'header'])->buildSearchQuery(['_search' => 'behandelaar:me'], 5, 11);

		$this->assertSame('jan', ($query['assignee'] ?? null));
	}//end testTheRequestedLanguageWinsOverTheAccountLanguage()

	/**
	 * A language the request did not ask for (the negotiation default) leaves the account language in charge.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-query-resolves-field-names-through-the-propertys-own-label-req-sqf-005
	 */
	public function testTheNegotiationDefaultDoesNotNameTheLanguage(): void {
		$query = $this->handler(language: 'en', uid: 'jan', requested: ['nl', 'default'])->buildSearchQuery(['_search' => 'behandelaar:me'], 5, 11);

		$this->assertArrayNotHasKey('assignee', $query);
		$this->assertSame('behandelaar:me', ($query['_search'] ?? null));
	}//end testTheNegotiationDefaultDoesNotNameTheLanguage()

	/**
	 * Without a caller, `me` matches nobody rather than dropping the filter.
	 *
	 * @return void
	 */
	public function testMeWithoutACallerMatchesNobody(): void {
		$query = $this->handler(language: 'nl', uid: null)->buildSearchQuery(['_search' => 'behandelaar:me'], 5, 11);

		$this->assertSame('__no-field-term-caller__', ($query['assignee'] ?? null));
	}//end testMeWithoutACallerMatchesNobody()

	/**
	 * A field term never overrides a filter given as a parameter.
	 *
	 * @return void
	 */
	public function testAFilterParameterIsNotOverridden(): void {
		$this->expectException(SearchTermSyntaxException::class);
		$this->handler(language: 'nl', uid: 'jan')->buildSearchQuery(['_search' => 'behandelaar:me', 'assignee' => 'piet'], 5, 11);
	}//end testAFilterParameterIsNotOverridden()

	/**
	 * A cross-table search keeps the term as typed: its field names belong to no one schema.
	 *
	 * @return void
	 */
	public function testACrossTableSearchKeepsTheTerm(): void {
		$query = $this->handler(language: 'nl', uid: 'jan')->buildSearchQuery(['_search' => 'behandelaar:me'], 5, [11, 12]);

		$this->assertSame('behandelaar:me', ($query['_search'] ?? null));
		$this->assertArrayNotHasKey('assignee', $query);
	}//end testACrossTableSearchKeepsTheTerm()

	/**
	 * The handler under test, over a schema with `assignee` named `behandelaar` in Dutch.
	 *
	 * @param string      $language The caller's language.
	 * @param string|null $uid      The caller, or null for none.
	 * @param array{0: string, 1: string}|null $requested The language the request asked for and its source, or null for no negotiation.
	 *
	 * @return SearchQueryHandler
	 */
	private function handler(string $language, ?string $uid, ?array $requested = null): SearchQueryHandler {
		$schema = new Schema();
		$schema->setProperties(
			['assignee' => ['type' => 'string', 'titles' => ['nl' => 'behandelaar']], 'title' => ['type' => 'string']]
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$references = $this->createMock(SearchReferenceResolver::class);
		$references->method('register')->willReturnArgument(0);
		$references->method('schema')->willReturnArgument(0);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$l10n = $this->createMock(IFactory::class);
		$l10n->method('findLanguage')->willReturn($language);

		$languages = null;
		if ($requested !== null) {
			$languages = $this->createMock(LanguageServiceInterface::class);
			$languages->method('getPreferredLanguage')->willReturn($requested[0]);
			$languages->method('getRequestedLanguageSource')->willReturn($requested[1]);
		}

		return new SearchQueryHandler(
			new SearchQueryHandlerServices(
				schemas: new SearchQuerySchemaLookup(
					schemaMapper: $schemas,
					referenceResolver: $references
				),
				lenses: new SearchQueryLensServices(
					viewScope: $this->createMock(ViewScopeApplier::class),
					userSession: $session
				),
				terms: new SearchQueryTermServices(
					l10nFactory: $l10n,
					requestLanguages: $languages
				),
				trail: new SearchTrailServices(
					settingsService: $this->createMock(SettingsServiceInterface::class),
					searchTrailService: $this->createMock(SearchTrailService::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);
	}//end handler()
}//end class
