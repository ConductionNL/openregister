<?php

/**
 * SearchTrailFiller unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailFiller;
use OCA\OpenRegister\Service\AuditSessionDigest;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The filler sets the search, the request and the user on a new trail.
 */
class SearchTrailFillerTest extends TestCase
{
	/**
	 * Request and user data land on the trail.
	 *
	 * @return void
	 */
	public function testFillSetsRequestAndUser(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');
		$request->method('getRequestUri')->willReturn('/api/objects');
		$request->method('getMethod')->willReturn('GET');
		$request->method('getHeader')->willReturnMap([['User-Agent', 'agent'], ['X-Session-ID', 'sess-1']]);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$trail = new SearchTrail();
		(new SearchTrailFiller($request, $session, $this->digest()))->fill($trail, ['_search' => 'x', '@self' => ['register' => '5', 'schema' => 'abc'], 'name' => 'n', '_order' => 'asc']);

		$this->assertSame('x', $trail->getSearchTerm());
		$this->assertSame(5, $trail->getRegister());
		$this->assertSame('5', $trail->getRegisterUuid());
		$this->assertNull($trail->getSchema());
		$this->assertSame('abc', $trail->getSchemaUuid());
		$this->assertSame(['asc'], $trail->getSortParameters());
		$this->assertSame(['name' => 'n'], $trail->getFilters());
		$this->assertSame('10.0.0.1', $trail->getIpAddress());
		$this->assertSame('agent', $trail->getUserAgent());
		$this->assertSame('/api/objects', $trail->getRequestUri());
		$this->assertSame('GET', $trail->getHttpMethod());
		$this->assertSame('alice', $trail->getUser());
		$this->assertSame('Alice', $trail->getUserName());
		$this->assertSame($this->digest()->of(sessionId: 'sess-1'), $trail->getSession());
	}//end testFillSetsRequestAndUser()

	/**
	 * The digest the instance's secret gives; the same secret every call.
	 *
	 * @return AuditSessionDigest
	 */
	private function digest(): AuditSessionDigest {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');

		return new AuditSessionDigest($config);
	}//end digest()

	/**
	 * Fill a trail from a request that carries the given session header.
	 *
	 * @param string $header The X-Session-ID header value.
	 *
	 * @return SearchTrail
	 */
	private function filled(string $header): SearchTrail {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnMap([['User-Agent', 'agent'], ['X-Session-ID', $header]]);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$trail = new SearchTrail();
		(new SearchTrailFiller($request, $session, $this->digest()))->fill($trail, []);

		return $trail;
	}//end filled()

	/**
	 * A client-supplied session header is stored as the keyed hash, never raw, and the same session gives the same value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function testASessionHeaderIsStoredAsAKeyedHashNotRaw(): void {
		$first = $this->filled(header: 'raw-session-id');
		$second = $this->filled(header: 'raw-session-id');

		$this->assertNotSame('raw-session-id', $first->getSession());
		$this->assertStringStartsWith(AuditSessionDigest::PREFIX, (string)$first->getSession());
		$this->assertTrue(AuditSessionDigest::isHashed($first->getSession()));
		$this->assertSame($this->digest()->of(sessionId: 'raw-session-id'), $first->getSession());
		$this->assertSame($first->getSession(), $second->getSession());
		$this->assertNotSame($first->getSession(), $this->filled(header: 'another-session')->getSession());
	}//end testASessionHeaderIsStoredAsAKeyedHashNotRaw()

	/**
	 * Without a session header and without a PHP session nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function testARequestWithoutASessionStoresNothing(): void {
		$this->assertSame('', session_id() ?: '', 'the CLI test run has no PHP session');
		$this->assertSame('', $this->filled(header: '')->getSession());
	}//end testARequestWithoutASessionStoresNothing()
}//end class
