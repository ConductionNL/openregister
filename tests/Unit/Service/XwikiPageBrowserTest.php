<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\XwikiPageBrowser}.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-xwiki/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Closure;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCA\OpenRegister\Service\LinkServiceRuntimeInterface;
use OCA\OpenRegister\Service\XwikiPageBrowser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The picker, the search and the row normalisation of the remote xWiki pages.
 */
class XwikiPageBrowserTest extends TestCase {

	private XwikiProvider&MockObject $provider;

	private LinkServiceRuntimeInterface&MockObject $runtime;

	/**
	 * Build the browser around the mocked provider, or around none.
	 *
	 * @param bool $providerAvailable Whether the resolver returns the provider.
	 *
	 * @return XwikiPageBrowser
	 */
	private function browser(bool $providerAvailable=true): XwikiPageBrowser {
		$this->provider = $this->createMock(XwikiProvider::class);
		$this->runtime  = $this->createMock(LinkServiceRuntimeInterface::class);
		$this->runtime->method('logger')->willReturn($this->createMock(LoggerInterface::class));

		$provider = $this->provider;
		$resolver = Closure::fromCallable(static fn (): ?XwikiProvider => ($providerAvailable === true) ? $provider : null);

		return new XwikiPageBrowser(providerResolver: $resolver, runtime: $this->runtime);
	}//end browser()

	public function testNormaliseRowFallsBackToTheReferenceForAnEmptyTitleAndNullsAnEmptyUrl(): void {
		$row = $this->browser()->normaliseRow(row: ['id' => 'Space.Page', 'title' => '', 'url' => '']);

		$this->assertSame(['reference' => 'Space.Page', 'title' => 'Space.Page', 'space' => '', 'url' => null], $row);
	}//end testNormaliseRowFallsBackToTheReferenceForAnEmptyTitleAndNullsAnEmptyUrl()

	public function testNormaliseRowKeepsTheGivenFields(): void {
		$row = $this->browser()->normaliseRow(row: ['reference' => 'A.B', 'title' => 'Bee', 'space' => 'A', 'url' => 'https://x.test/b']);

		$this->assertSame(['reference' => 'A.B', 'title' => 'Bee', 'space' => 'A', 'url' => 'https://x.test/b'], $row);
	}//end testNormaliseRowKeepsTheGivenFields()

	public function testAvailablePagesPassesTheSearchFilterAndCountsTheRows(): void {
		$browser = $this->browser();
		$this->provider->expects($this->once())->method('list')
			->with($this->anything(), ['_search' => 'hello'])
			->willReturn([['reference' => 'A.B', 'title' => 'Bee'], 'not-a-row']);

		$answer = $browser->availablePages(search: 'hello');

		$this->assertSame(1, $answer['total']);
		$this->assertSame('A.B', $answer['results'][0]['reference']);
	}//end testAvailablePagesPassesTheSearchFilterAndCountsTheRows()

	public function testAvailablePagesIsUnavailableWithoutAProvider(): void {
		$answer = $this->browser(providerAvailable: false)->availablePages();

		$this->assertTrue($answer['unavailable']);
		$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_DOWN, $answer['cause']);
		$this->assertSame([], $answer['results']);
	}//end testAvailablePagesIsUnavailableWithoutAProvider()

	public function testAnUpstreamFailureDegradesToTheUpstreamCause(): void {
		$browser = $this->browser();
		$this->provider->method('list')->willThrowException(new \RuntimeException('boom'));

		$answer = $browser->availablePages();

		$this->assertSame(ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN, $answer['cause']);
	}//end testAnUpstreamFailureDegradesToTheUpstreamCause()

	public function testASourceErrorKeepsItsOwnCause(): void {
		$browser = $this->browser();
		$this->provider->method('list')->willThrowException(
			new ProviderUnavailableException(message: 'no source', cause: ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING)
		);

		$answer = $browser->availablePages();

		$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, $answer['cause']);
	}//end testASourceErrorKeepsItsOwnCause()

	public function testSearchClampsTheLimitAndBuildsTheProviderPage(): void {
		$browser = $this->browser();
		$this->provider->expects($this->once())->method('list')
			->with($this->anything(), ['_limit' => 100, '_page' => 3, '_search' => 'term'])
			->willReturn([]);

		$answer = $browser->search(query: new ListQuery(limit: 500, offset: 200, search: '  term '));

		$this->assertSame(100, $answer['limit']);
		$this->assertSame(200, $answer['offset']);
		$this->assertSame(0, $answer['total']);
	}//end testSearchClampsTheLimitAndBuildsTheProviderPage()

	public function testADegradedSearchKeepsTheLimitAndOffset(): void {
		$answer = $this->browser(providerAvailable: false)->search(query: new ListQuery(limit: 10, offset: 20, search: null));

		$this->assertTrue($answer['unavailable']);
		$this->assertSame(10, $answer['limit']);
		$this->assertSame(20, $answer['offset']);
	}//end testADegradedSearchKeepsTheLimitAndOffset()
}//end class
