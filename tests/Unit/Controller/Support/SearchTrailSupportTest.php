<?php

/**
 * The search trail controller's support classes: the export rows, the request period and the gates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use OCA\OpenRegister\Controller\Support\AuditorOrAdminGate;
use OCA\OpenRegister\Controller\Support\SearchTrailControllerServices;
use OCA\OpenRegister\Controller\Support\SearchTrailExportFile;
use OCA\OpenRegister\Controller\Support\SearchTrailQueryParams;
use OCA\OpenRegister\Controller\Support\SessionPrincipal;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailRowsInterface;
use OCA\OpenRegister\Service\SearchPeriod;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Pins the export rows, the request period and the gates the controller reads through its support classes.
 */
class SearchTrailSupportTest extends TestCase {
	public function testExportRowsWriteDatesAsAtomAndAddTheParametersOnlyWithMetadata(): void {
		$trail = new class {
			public function __call(string $name, array $arguments): mixed {
				return match ($name) {
					'getCreated' => new DateTime('2026-03-04T05:06:07+00:00'),
					'getSearchTerm' => 'beleid',
					'getQueryParameters' => ['q' => 'beleid'],
					default => null,
				};
			}
		};

		$file  = new SearchTrailExportFile();
		$plain = $file->rows([$trail], false);
		$full  = $file->rows([$trail], true);

		$this->assertSame('2026-03-04T05:06:07+00:00', $plain[0]['created']);
		$this->assertSame('beleid', $plain[0]['search_term']);
		$this->assertArrayNotHasKey('search_parameters', $plain[0]);
		$this->assertSame(['q' => 'beleid'], $full[0]['search_parameters']);
	}

	public function testThePeriodReadsFromAndToAndIgnoresAnInvalidDate(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['from' => '2026-01-01', 'to' => 'not a date']);

		$period = (new SearchTrailQueryParams(request: $request))->period();

		$this->assertInstanceOf(SearchPeriod::class, $period);
		$this->assertSame('2026-01-01', $period->from?->format('Y-m-d'));
		$this->assertNull($period->to);
	}

	public function testThePageLinksRewriteThePageOfTheRequestUri(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRequestUri')->willReturn('https://x/api/search-trails?_page=2');

		$links = (new SearchTrailQueryParams(request: $request))->pageLinks()->around(2, 3);

		$this->assertSame(['next' => 'https://x/api/search-trails?_page=3', 'prev' => 'https://x/api/search-trails?_page=1'], $links);
	}

	public function testTheServicesHandOutTheAuditorGate(): void {
		$services = new SearchTrailControllerServices(
			new SessionPrincipal(userSession: $this->createMock(IUserSession::class), groupManager: $this->createMock(IGroupManager::class)),
			$this->createMock(SearchTrailServiceInterface::class),
			$this->createMock(SearchTrailRowsInterface::class)
		);

		$this->assertInstanceOf(AuditorOrAdminGate::class, $services->auditorGate());
	}

	public function testTheServicesHandOutTheAdminGate(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$services = new SearchTrailControllerServices(
			new SessionPrincipal(userSession: $session, groupManager: $this->createMock(IGroupManager::class)),
			$this->createMock(SearchTrailServiceInterface::class),
			$this->createMock(SearchTrailRowsInterface::class)
		);

		$this->assertSame(401, $services->adminGate()->refusal(forbidden: 'no')?->getStatus());
	}
}//end class
