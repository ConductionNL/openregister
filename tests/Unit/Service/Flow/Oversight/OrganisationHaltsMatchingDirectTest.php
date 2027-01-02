<?php

/**
 * OrganisationHaltService::haltsMatching called by name: the halts, of any organisation, whose node-type prefix the node type starts with.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Oversight;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Flow\Oversight\HaltRequest;
use OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltRecords;
use OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltService;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for {@see OrganisationHaltService::haltsMatching()}.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltTrail::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Oversight\HaltRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditChange::class)]
final class OrganisationHaltsMatchingDirectTest extends TestCase {

	/**
	 * The app config value store, in memory.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The service over an in-memory app config, signed in as an administrator.
	 *
	 * @return OrganisationHaltService The service.
	 */
	private function service(): OrganisationHaltService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$app . '/' . $key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$app . '/' . $key] = $value;
				return true;
			}
		);

		$audit = $this->createMock(originalClassName: AuditEntryWriterInterface::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('ops-admin');
		$user->method('getDisplayName')->willReturn('Ops Admin');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$organisations = $this->createMock(originalClassName: TenancyInterface::class);
		$organisations->method('organisation')->willReturnCallback(
			static function (string $uuid): Organisation {
				$organisation = new Organisation();
				$organisation->setUuid($uuid);
				return $organisation;
			}
		);

		return new OrganisationHaltService(
			records: new OrganisationHaltRecords(appConfig: $appConfig, audit: $audit),
			session: $session,
			organisations: $organisations,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end service()

	/**
	 * Each halt as "organisation:prefix", in engage order.
	 *
	 * @param array<int, array<string, string>> $halts The halts.
	 *
	 * @return array<int, string> The keys.
	 */
	private static function keys(array $halts): array {
		return array_map(static fn (array $halt): string => $halt['organisation'] . ':' . $halt['nodeTypePrefix'], $halts);
	}//end keys()

	/**
	 * Without halts nothing matches.
	 *
	 * @return void
	 */
	public function testNoHaltsMatchesNothing(): void {
		self::assertSame(expected: [], actual: $this->service()->haltsMatching(nodeType: 'hermiq.agent-tick'));
	}//end testNoHaltsMatchesNothing()

	/**
	 * Every organisation's halt whose prefix the node type starts with matches; other apps' and narrower prefixes do not; the list is re-indexed.
	 *
	 * @return void
	 */
	public function testMatchesThePrefixedHaltsOfEveryOrganisation(): void {
		$halts = $this->service();
		$halts->engage(new HaltRequest(organisation: 'org-a', app: 'pipelinq', reason: 'Incident 7'));
		$halts->engage(new HaltRequest(organisation: 'org-a', app: 'hermiq', reason: 'Incident 42'));
		$halts->engage(new HaltRequest(organisation: 'org-b', app: 'hermiq', reason: 'Incident 43', nodeTypePrefix: 'hermiq.agent-'));
		$halts->engage(new HaltRequest(organisation: 'org-c', app: 'hermiq', reason: 'Incident 44', nodeTypePrefix: 'hermiq.mail'));

		$matching = $halts->haltsMatching(nodeType: 'hermiq.agent-tick');

		self::assertSame(expected: ['org-a:hermiq.', 'org-b:hermiq.agent-'], actual: self::keys(halts: $matching));
		self::assertSame(expected: [0, 1], actual: array_keys($matching));
		self::assertSame(expected: ['org-a:hermiq.', 'org-c:hermiq.mail'], actual: self::keys(halts: $halts->haltsMatching(nodeType: 'hermiq.mail-send')));
		self::assertSame(expected: ['org-a:pipelinq.'], actual: self::keys(halts: $halts->haltsMatching(nodeType: 'pipelinq.ticket')));
	}//end testMatchesThePrefixedHaltsOfEveryOrganisation()

	/**
	 * The match is a prefix match, not a substring match: 'xhermiq.' does not start with 'hermiq.'.
	 *
	 * @return void
	 */
	public function testAPrefixMustStartTheNodeType(): void {
		$halts = $this->service();
		$halts->engage(new HaltRequest(organisation: 'org-a', app: 'hermiq', reason: 'Incident 42'));

		self::assertSame(expected: [], actual: $halts->haltsMatching(nodeType: 'openregister.hermiq.tick'));
		self::assertSame(expected: [], actual: $halts->haltsMatching(nodeType: 'hermiq'));
	}//end testAPrefixMustStartTheNodeType()

	/**
	 * An empty node type matches no halt, even though every string starts with ''.
	 *
	 * @return void
	 */
	public function testAnEmptyNodeTypeMatchesNothing(): void {
		$halts = $this->service();
		$halts->engage(new HaltRequest(organisation: 'org-a', app: 'hermiq', reason: 'Incident 42'));

		self::assertSame(expected: [], actual: $halts->haltsMatching(nodeType: ''));
	}//end testAnEmptyNodeTypeMatchesNothing()

	/**
	 * A stored halt with an empty prefix still matches no empty node type, but does match every named one.
	 *
	 * @return void
	 */
	public function testAStoredEmptyPrefixNeverMatchesAnEmptyNodeType(): void {
		$halts = $this->service();
		$this->config['openregister/' . OrganisationHaltService::CONFIG_KEY] = (string) json_encode(
			[['id' => 'h-1', 'organisation' => 'org-a', 'app' => 'hermiq', 'nodeTypePrefix' => '']]
		);

		self::assertSame(expected: [], actual: $halts->haltsMatching(nodeType: ''));
		self::assertSame(expected: ['org-a:'], actual: self::keys(halts: $halts->haltsMatching(nodeType: 'openregister.http')));
	}//end testAStoredEmptyPrefixNeverMatchesAnEmptyNodeType()
}//end class
