<?php

/**
 * Every grant writing action calls the grant ceiling.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Lists the grant writing routes and proves each reaches GrantCeiling.
 *
 * A write route whose name speaks of sharing, grants, tokens or credentials
 * must be listed here: either as a grant write, whose action is followed
 * through its private helpers until one calls `GrantCeiling::assertWithin()`,
 * or as not a grant write of register or schema rights, with the reason. A
 * new such route without either fails the test, so a new grant path cannot
 * land unguarded.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */
class GrantCeilingCoverageTest extends TestCase {

	/**
	 * Route name => [controller class, action] for every route that writes a right.
	 */
	private const GRANT_WRITES = [
		'schemas#update' => ['SchemasController', 'update'],
		'schemas#patch' => ['SchemasController', 'patch'],
		'schemas#uploadUpdate' => ['SchemasController', 'uploadUpdate'],
		'schemas#publishDraft' => ['SchemasController', 'publishDraft'],
		'registers#update' => ['RegistersController', 'update'],
		'registers#patch' => ['RegistersController', 'patch'],
		'objectSharing#createShare' => ['ObjectSharingController', 'createShare'],
		'objectSharing#createLink' => ['ObjectSharingController', 'createLink'],
		'objectSharing#inviteByEmail' => ['ObjectSharingController', 'inviteByEmail'],
		'personalTokenGrants#update' => ['PersonalTokenGrantsController', 'update'],
	];

	/**
	 * Services a grant write may hand the judgement to: short class name => method that must reach the ceiling.
	 */
	private const CEILING_SERVICES = [
		'TokenGrantCeiling' => 'refusal',
	];

	/**
	 * Helpers a controller hands the judgement to, as the call it makes => the class that must reach the ceiling.
	 */
	private const CEILING_CHECKS = [
		'$this->ceiling->refusal(' => 'OCA\\OpenRegister\\Controller\\Support\\ObjectGrantCeilingCheck',
	];

	/**
	 * Write routes that match the name filter but grant no register or schema right, each with why.
	 */
	private const NOT_A_RIGHTS_GRANT = [
		'Settings\\ApiTokenSettings#saveApiTokens' => 'stores tokens for outside services (GitHub, GitLab), no OpenRegister right',
		'Settings\\ApiTokenSettings#testGitHubToken' => 'tests an outside service token, stores nothing',
		'Settings\\ApiTokenSettings#testGitLabToken' => 'tests an outside service token, stores nothing',
		'userSettings#setGitHubToken' => 'stores the caller\'s own GitHub token, no OpenRegister right',
		'credential#brokerRequest' => 'uses a stored outside credential, grants nothing',
		'credential#sessionBrokerRequest' => 'uses a stored outside credential, grants nothing',
		'credential#create' => 'stores an outside credential, no OpenRegister right',
		'credential#update' => 'changes an outside credential, no OpenRegister right',
		'credential#registerApp' => 'registers an app as a credential consumer, no OpenRegister right',
		'credential#updateShares' => 'shares use of an outside credential, owner only, no OpenRegister right',
		'credentialOauth2#start' => 'starts an outside OAuth flow, grants nothing',
		'credentialProviderApproval#approve' => 'administrator-only approval of a credential provider',
		'credentialProviderApproval#reject' => 'administrator-only rejection of a credential provider',
		'credentialProviderApproval#revoke' => 'administrator-only revocation of a credential provider',
		'federation#createShare' => 'administrator-only federation agreement with another instance',
		'federation#renewShare' => 'administrator-only federation agreement with another instance',
		'federation#acceptShare' => 'administrator-only federation agreement with another instance',
		'federation#declineShare' => 'declines an incoming federation share, grants nothing',
		'flowShare#updateShares' => 'shares a flow definition, owner only, no register or schema right',
		'shareLinks#create' => 'a Nextcloud file share of an object\'s file; Nextcloud\'s share manager refuses a reshare beyond the sharer\'s file rights',
		'objectSharing#setScope' => 'changes who reads one object; only its owner or an administrator may',
		'objectSharing#setDeny' => 'replaces one object\'s deny list, which only takes rights away; only its owner or an administrator may (ObjectDenyWriter::requireOwnerOrAdmin)',
		'personalTokenGrants#preview' => 'answers what a grant would allow, stores nothing',
		'personalTokenGrants#resolve' => 'reads the grant a pasted token carries, stores nothing',
		'machineCredentials#create' => 'administrator-only (route admin check and isAdministrator()), where the ceiling never binds',
		'hardeningHeldGrant#confirm' => 'administrator-only (route admin check): a second administrator confirms a grant instance hardening held',
		'hardeningHeldGrant#reject' => 'administrator-only (route admin check): a second administrator rejects a held grant, granting nothing',
		'derivedGrants#reapply' => 're-runs the claim rules; they are only written with occ config:app:set (administrator-only)',
	];

	/**
	 * Every write route the filter finds is listed, as a grant write or with a reason.
	 *
	 * @return void
	 */
	public function testEveryGrantShapedWriteRouteIsListed(): void {
		$unlisted = [];
		foreach ($this->writeRouteNames() as $name) {
			if (preg_match(pattern: '/shar|grant|token|credential/i', subject: $name) !== 1) {
				continue;
			}

			if (isset(self::GRANT_WRITES[$name]) === false && isset(self::NOT_A_RIGHTS_GRANT[$name]) === false) {
				$unlisted[] = $name;
			}
		}

		$this->assertSame(
			[],
			$unlisted,
			'list each route here: a grant write that calls GrantCeiling, or not a rights grant with the reason'
		);
	}//end testEveryGrantShapedWriteRouteIsListed()

	/**
	 * Every grant writing action reaches GrantCeiling::assertWithin() through its own helpers.
	 *
	 * @return void
	 */
	public function testEveryGrantWriteCallsTheCeiling(): void {
		$routes  = $this->writeRouteNames();
		$missing = [];
		foreach (self::GRANT_WRITES as $name => [$controller, $action]) {
			$this->assertContains($name, $routes, $name.' is no longer a write route; update GRANT_WRITES');
			$class = 'OCA\\OpenRegister\\Controller\\'.$controller;
			if ($this->reachesTheCeiling(class: $class, method: $action, seen: []) === false) {
				$missing[] = $controller.'::'.$action;
			}
		}

		$this->assertSame([], $missing, 'these grant writes do not call GrantCeiling');
	}//end testEveryGrantWriteCallsTheCeiling()

	/**
	 * Whether a method, or a method of the same class it calls through $this, calls the ceiling.
	 *
	 * @param string             $class  The class.
	 * @param string             $method The method.
	 * @param array<string,bool> $seen   Methods already followed.
	 *
	 * @return bool True when `->assertWithin(` is reached.
	 */
	private function reachesTheCeiling(string $class, string $method, array $seen): bool {
		if (isset($seen[$method]) === true || method_exists($class, $method) === false) {
			return false;
		}

		$seen[$method] = true;
		$body          = $this->body(class: $class, method: $method);
		if (str_contains($body, '->assertWithin(') === true) {
			return true;
		}

		foreach (self::CEILING_SERVICES as $service => $serviceMethod) {
			if (str_contains($body, $service) === true && str_contains($body, '->'.$serviceMethod.'(') === true
				&& $this->reachesTheCeiling(class: 'OCA\\OpenRegister\\Service\\Authorization\\'.$service, method: $serviceMethod, seen: []) === true
			) {
				return true;
			}
		}

		foreach (self::CEILING_CHECKS as $call => $checkClass) {
			if (str_contains($body, $call) === true && $this->reachesTheCeiling(class: $checkClass, method: 'refusal', seen: []) === true) {
				return true;
			}
		}

		preg_match_all(pattern: '/\$this->([a-zA-Z0-9_]+)\(/', subject: $body, matches: $calls);
		foreach (array_unique($calls[1]) as $callee) {
			if ($this->reachesTheCeiling(class: $class, method: $callee, seen: $seen) === true) {
				return true;
			}
		}

		return $this->collaboratorReachesTheCeiling(class: $class, body: $body);
	}//end reachesTheCeiling()

	/**
	 * Whether a call on a collaborator the class holds in a typed property
	 * (`$this->writer->respond(`) reaches the ceiling inside that collaborator.
	 *
	 * @param class-string $class The class whose method body is read.
	 * @param string       $body  The method body.
	 *
	 * @return bool
	 */
	private function collaboratorReachesTheCeiling(string $class, string $body): bool {
		preg_match_all(pattern: '/\$this->([a-zA-Z0-9_]+)->([a-zA-Z0-9_]+)\(/', subject: $body, matches: $calls, flags: PREG_SET_ORDER);
		foreach ($calls as [, $property, $callee]) {
			if (property_exists($class, $property) === false) {
				continue;
			}

			$type = (new \ReflectionProperty($class, $property))->getType();
			if (($type instanceof \ReflectionNamedType) === false || $type->isBuiltin() === true
				|| str_starts_with($type->getName(), 'OCA\\OpenRegister\\') === false
			) {
				continue;
			}

			if ($this->reachesTheCeiling(class: $type->getName(), method: $callee, seen: []) === true) {
				return true;
			}
		}

		return false;
	}//end collaboratorReachesTheCeiling()

	/**
	 * A method's source text.
	 *
	 * @param string $class  The class.
	 * @param string $method The method.
	 *
	 * @return string The source.
	 */
	private function body(string $class, string $method): string {
		$reflection = new ReflectionMethod($class, $method);
		$lines      = file(filename: (string)$reflection->getFileName());
		$start      = ($reflection->getStartLine() - 1);

		return implode('', array_slice($lines, $start, ($reflection->getEndLine() - $start)));
	}//end body()

	/**
	 * The names of every POST, PUT or PATCH route.
	 *
	 * @return array<int, string> The route names.
	 */
	private function writeRouteNames(): array {
		$file  = \OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes::expanded();
		$names = [];
		foreach (array_merge(($file['routes'] ?? []), ($file['ocs'] ?? [])) as $route) {
			if (in_array(strtoupper((string)($route['verb'] ?? 'GET')), ['POST', 'PUT', 'PATCH'], true) === true) {
				$names[] = (string)$route['name'];
			}
		}

		return array_values(array_unique($names));
	}//end writeRouteNames()
}//end class
