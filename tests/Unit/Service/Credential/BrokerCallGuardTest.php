<?php

/**
 * Unit tests for BrokerCallGuard: the path check, the allow-rules and the host lock.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\BrokerCallGuard;
use OCA\OpenRegister\Service\Credential\BrokerCallRun;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Guards 3 and 4 of the broker, called directly.
 */
final class BrokerCallGuardTest extends TestCase {

	/**
	 * The guard over a silent logger.
	 *
	 * @return BrokerCallGuard
	 */
	private function guard(): BrokerCallGuard {
		return new BrokerCallGuard(logger: $this->createMock(LoggerInterface::class));
	}//end guard()

	/**
	 * A run against a provider with one GET rule on /repos/*.
	 *
	 * @param array<string, mixed> $provider Overrides for the provider.
	 *
	 * @return BrokerCallRun
	 */
	private function callRun(array $provider=[]): BrokerCallRun {
		$run = new BrokerCallRun();
		$run->credentialId = 'cred-1';
		$run->method = 'GET';
		$run->path = '/repos/x';
		$run->matchPath = '/repos/x';
		$run->provider = $provider + [
			'baseUrl' => 'https://api.example.org',
			'allowRules' => [['method' => 'get', 'pathPattern' => '/repos/*']],
		];
		return $run;
	}//end callRun()

	public function testAPlainPathIsDecodedForMatchingAndTheQueryDropped(): void {
		self::assertSame('/repos/a b', $this->guard()->normalisePath(path: '/repos/a%20b?page=2'));
	}//end testAPlainPathIsDecodedForMatchingAndTheQueryDropped()

	/**
	 * Paths the guard refuses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function refusedPaths(): array {
		return [
			'empty' => [''],
			'relative' => ['repos/x'],
			'protocol-relative' => ['//evil.example/x'],
			'traversal' => ['/repos/../admin'],
			'encoded traversal' => ['/repos/%2e%2e/admin'],
			'fragment' => ['/repos/x#y'],
			'encoded query' => ['/repos/x%3Fa=b'],
			'encoded fragment' => ['/repos/x%23y'],
		];
	}//end refusedPaths()

	#[DataProvider('refusedPaths')]
	public function testAnUnsafePathIsRefused(string $path): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->guard()->normalisePath(path: $path);
	}//end testAnUnsafePathIsRefused()

	public function testAMatchingRuleAllowsTheCall(): void {
		$this->guard()->assertRuleAllowed(run: $this->callRun());
		$this->addToAssertionCount(1);
	}//end testAMatchingRuleAllowsTheCall()

	public function testAnotherMethodIsRefusedAndTheReasonIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')
			->with('[CredentialBrokerService] request denied: no allow-rule matches POST /repos/x', ['credential' => 'cred-1']);
		$run = $this->callRun();
		$run->method = 'POST';

		$this->expectException(CredentialAccessDeniedException::class);
		$this->expectExceptionMessage('Request not permitted');
		(new BrokerCallGuard(logger: $logger))->assertRuleAllowed(run: $run);
	}//end testAnotherMethodIsRefusedAndTheReasonIsLogged()

	public function testAProviderWithoutRulesRefusesEverything(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->guard()->assertRuleAllowed(run: $this->callRun(provider: ['allowRules' => 'none']));
	}//end testAProviderWithoutRulesRefusesEverything()

	public function testTheUrlIsTheBaseUrlAndThePath(): void {
		self::assertSame('https://api.example.org/repos/x', $this->guard()->resolveAndLockUrl(run: $this->callRun()));
	}//end testTheUrlIsTheBaseUrlAndThePath()

	public function testAPathThatLeavesTheProviderHostIsRefused(): void {
		$run = $this->callRun();
		$run->path = '@evil.example/x';

		$this->expectException(CredentialAccessDeniedException::class);
		$this->guard()->resolveAndLockUrl(run: $run);
	}//end testAPathThatLeavesTheProviderHostIsRefused()

	public function testAProviderWithoutAHostIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->guard()->resolveAndLockUrl(run: $this->callRun(provider: ['baseUrl' => '']));
	}//end testAProviderWithoutAHostIsRefused()

	public function testThePerCredentialHostIsUsedWhenTheProviderAsksForIt(): void {
		$run = $this->callRun(provider: ['baseUrlFrom' => 'instanceBaseUrl']);
		$run->data = ['instanceBaseUrl' => 'https://gitlab.example.org'];

		self::assertSame('https://gitlab.example.org/repos/x', $this->guard()->resolveAndLockUrl(run: $run));
	}//end testThePerCredentialHostIsUsedWhenTheProviderAsksForIt()

	public function testAnUnusablePerCredentialHostIsRefused(): void {
		$run = $this->callRun(provider: ['baseUrlFrom' => 'instanceBaseUrl']);
		$run->data = ['instanceBaseUrl' => 'http://127.0.0.1'];

		$this->expectException(CredentialAccessDeniedException::class);
		$this->guard()->resolveAndLockUrl(run: $run);
	}//end testAnUnusablePerCredentialHostIsRefused()

	public function testAnUnknownBaseUrlSourceIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);
		$this->guard()->resolveAndLockUrl(run: $this->callRun(provider: ['baseUrlFrom' => 'somewhereElse']));
	}//end testAnUnknownBaseUrlSourceIsRefused()
}//end class
