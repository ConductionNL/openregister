<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * No endpoint a signed-in screen calls is capped by a per-IP anonymous limit.
 *
 * Nextcloud's RateLimitingMiddleware applies a method's `#[AnonRateLimit]` to
 * signed-in users too when the method declares no `#[UserRateLimit]`, counted
 * per IP address. Every editor behind one office or proxy address then shares
 * one bucket (BUG-RATE-1, #11361). So every method with an anonymous limit
 * either declares a finite user limit at least as high, or is listed below as
 * an endpoint signed-in screens do not call.
 *
 * Read from the source, like Nextcloud reads the attributes: a unit test
 * cannot boot the middleware.
 *
 * @package OCA\OpenRegister\Tests\Unit\Controller
 */
class SignedInRateLimitSweepTest extends TestCase {

	/**
	 * Endpoints with only an anonymous limit, by `Controller::method`: callers
	 * are servers, feeds, public links or probes, not a signed-in screen.
	 *
	 * @var array<string, string>
	 */
	private const ANONYMOUS_ONLY = [
		'AccessLinkController::open' => 'public access link',
		'AccessLinkController::download' => 'public access link',
		'AccessLinkController::comment' => 'public access link',
		'AccessLinkController::upload' => 'public access link',
		'AccessLinkJourneyController::show' => 'public access link journey',
		'AccessLinkJourneyController::submit' => 'public access link journey',
		'AccessLinkPageController::show' => 'public access link page',
		'CalendarFeedController::feed' => 'calendar client with a feed token',
		'CaseTokenController::resolve' => 'public case token',
		'ChatHealthController::health' => 'health probe',
		'CredentialOauth2Controller::callback' => 'OAuth provider redirect',
		'CredentialOauth2Controller::clientMetadata' => 'OAuth provider fetch',
		'FederationController::objects' => 'remote server',
		'FederationController::object' => 'remote server',
		'FederationController::createObject' => 'remote server',
		'FederationController::updateObject' => 'remote server',
		'FederationController::deleteObject' => 'remote server',
		'FederationController::meta' => 'remote server',
		'FlowWebhookController::receive' => 'inbound webhook',
		'GenericDashboardController::publicPage' => 'public dashboard page',
		'GenericHealthController::index' => 'health probe',
		'GenericMetricsController::index' => 'metrics scraper',
		'GenericReadinessController::index' => 'readiness probe',
		'McpController::discover' => 'MCP client discovery',
		'ObjectShareLinkController::show' => 'public share link',
		'PublicFormPageController::show' => 'public form page',
		'RemoteObjectGrantController::object' => 'remote server with a grant',
		'SurveyAnswerController::show' => 'public survey link',
		'SurveyAnswerController::submit' => 'public survey link',
		'UserController::login' => 'signing in',
		'UserController::logout' => 'signing out',
		'WebPushController::hexIcon' => 'push service worker',
		'WebPushController::hexBadge' => 'push service worker',
		'WellKnownController::securityTxt' => 'well-known file',
		'WellKnownController::index' => 'well-known file',
	];

	/**
	 * Every anonymous-only method is a listed non-screen endpoint.
	 *
	 * @return void
	 */
	public function testEveryAnonymousLimitHasAUserLimitOrAReason(): void {
		$unlisted = [];
		foreach ($this->limits() as $endpoint => $limits) {
			if ($limits['user'] === null && isset(self::ANONYMOUS_ONLY[$endpoint]) === false) {
				$unlisted[] = $endpoint;
			}
		}

		$this->assertSame([], $unlisted, 'signed-in callers of these share one per-IP bucket; add a UserRateLimit or list the endpoint with a reason');
	}

	/**
	 * A listed endpoint that gained a user limit leaves the list.
	 *
	 * @return void
	 */
	public function testTheListHoldsNoStaleEntry(): void {
		$limits = $this->limits();
		foreach (array_keys(self::ANONYMOUS_ONLY) as $endpoint) {
			$this->assertArrayHasKey($endpoint, $limits, $endpoint . ' no longer has an anonymous limit');
			$this->assertNull($limits[$endpoint]['user'], $endpoint . ' has a user limit now; drop it from the list');
		}
	}

	/**
	 * A user limit is finite and never lower than the anonymous one.
	 *
	 * @return void
	 */
	public function testAUserLimitIsNotTighterThanTheAnonymousOne(): void {
		$checked = 0;
		foreach ($this->limits() as $endpoint => $limits) {
			if ($limits['user'] === null || $limits['user'] === 'PHP_INT_MAX') {
				continue;
			}

			$this->assertGreaterThanOrEqual((int) $limits['anon'], (int) $limits['user'], $endpoint);
			$checked++;
		}

		$this->assertGreaterThan(20, $checked);
	}

	/**
	 * Anonymous and user limits per `Controller::method`, for methods with an anonymous limit.
	 *
	 * @return array<string, array{anon: string, user: string|null}>
	 */
	private function limits(): array {
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/lib'));
		foreach ($files as $file) {
			if (str_ends_with($file->getFilename(), 'Controller.php') === false) {
				continue;
			}

			$class = substr($file->getFilename(), 0, -4);
			preg_match_all('/((?:\t#\[[^\n]*\]\n)+)\tpublic function (\w+)\(/', (string) file_get_contents($file->getPathname()), $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				if (preg_match('/#\[AnonRateLimit\(limit: (\w+)/', $match[1], $anon) !== 1) {
					continue;
				}

				$user = null;
				if (preg_match('/#\[UserRateLimit\(limit: (\w+)/', $match[1], $userLimit) === 1) {
					$user = $userLimit[1];
				}

				$found[$class . '::' . $match[2]] = ['anon' => $anon[1], 'user' => $user];
			}
		}

		return $found;
	}
}//end class
