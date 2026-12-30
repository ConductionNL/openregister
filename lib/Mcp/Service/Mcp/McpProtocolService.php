<?php

/**
 * MCP Protocol Service
 *
 * Handles Model Context Protocol (MCP) standard handshake, session management,
 * and protocol-level operations for the OpenRegister MCP server.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Service\Mcp;

use OCP\ICache;
use OCP\ICacheFactory;
use OCP\Security\ISecureRandom;
use Psr\Log\LoggerInterface;

/**
 * McpProtocolService manages MCP protocol handshake and sessions
 *
 * Implements the MCP standard initialize/ping methods and session
 * management via Nextcloud's distributed cache (APCu).
 *
 * @psalm-suppress UnusedClass - Injected via DI container
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class McpProtocolService {

	/**
	 * MCP protocol version supported by this server
	 *
	 * @var string
	 */
	private const PROTOCOL_VERSION = '2025-03-26';

	/**
	 * Server name reported in MCP initialize response
	 *
	 * @var string
	 */
	private const SERVER_NAME = 'OpenRegister';

	/**
	 * Server version reported in MCP initialize response
	 *
	 * @var string
	 */
	private const SERVER_VERSION = '1.0.0';

	/**
	 * Session TTL in seconds (1 hour)
	 *
	 * @var int
	 */
	private const SESSION_TTL = 3600;

	/**
	 * What the server offers, as the initialize answer declares it.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private const CAPABILITIES = [
		'tools' => ['listChanged' => false],
		'resources' => [
			'subscribe' => false,
			'listChanged' => false,
		],
	];

	/**
	 * The instructions the initialize answer gives the client.
	 *
	 * @var string
	 */
	// phpcs:ignore Generic.Files.LineLength.MaxExceeded
	private const INSTRUCTIONS = 'OpenRegister is a flexible data register platform for Nextcloud. Use tools to manage registers, schemas, and objects. Use resources to browse available data.';

	/**
	 * Distributed cache for MCP sessions, created on first use
	 *
	 * @var ICache|null
	 */
	private ?ICache $sessionCache = null;

	/**
	 * McpProtocolService constructor
	 *
	 * @param ICacheFactory $cacheFactory Nextcloud cache factory
	 * @param ISecureRandom $secureRandom Secure random generator
	 * @param LoggerInterface $logger Logger
	 */
	public function __construct(
		private readonly ICacheFactory $cacheFactory,
		private readonly ISecureRandom $secureRandom,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The distributed session cache, created on first use.
	 *
	 * @return ICache The cache.
	 */
	private function sessions(): ICache {
		if ($this->sessionCache === null) {
			$this->sessionCache = $this->cacheFactory->createDistributed(prefix: 'openregister_mcp_sessions');
		}

		return $this->sessionCache;
	}//end sessions()

	/**
	 * Handle MCP initialize request
	 *
	 * Creates a new MCP session and returns server capabilities.
	 *
	 * @param array $params Initialize parameters from client
	 * @param string $userId Authenticated Nextcloud user ID
	 *
	 * @return array{result: array, sessionId: string} Result and session ID
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-standard-protocol-endpoint-json-rpc-20
	 */
	public function initialize(array $params, string $userId): array {
		$sessionId = $this->createSession(userId: $userId);

		return [
			'result' => [
				'protocolVersion' => self::PROTOCOL_VERSION,
				'capabilities' => self::CAPABILITIES,
				'serverInfo' => ['name' => self::SERVER_NAME, 'version' => self::SERVER_VERSION],
				'instructions' => self::INSTRUCTIONS,
			],
			'sessionId' => $sessionId,
		];
	}//end initialize()

	/**
	 * Handle MCP ping request
	 *
	 * @return array Empty result per MCP spec
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-standard-protocol-endpoint-json-rpc-20
	 */
	public function ping(): array {
		return [];
	}//end ping()

	/**
	 * Create a new MCP session
	 *
	 * @param string $userId Nextcloud user ID to associate with session
	 *
	 * @return string Generated session ID (UUID v4 format)
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-standard-protocol-endpoint-json-rpc-20
	 */
	public function createSession(string $userId): string {
		$sessionId = $this->secureRandom->generate(length: 32, characters: ISecureRandom::CHAR_ALPHANUMERIC);
		$this->sessions()->set(key: $sessionId, value: $userId, ttl: self::SESSION_TTL);
		$this->logger->debug(message: '[MCP] Session created', context: ['sessionId' => $sessionId, 'userId' => $userId]);

		return $sessionId;
	}//end createSession()

	/**
	 * Validate an MCP session ID
	 *
	 * @param string $sessionId Session ID from Mcp-Session-Id header
	 *
	 * @return string|null User ID if valid, null if expired/invalid
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-standard-protocol-endpoint-json-rpc-20
	 */
	public function validateSession(string $sessionId): ?string {
		$userId = $this->sessions()->get(key: $sessionId);

		if ($userId === null) {
			$this->logger->debug(
				message: '[MCP] Invalid or expired session',
				context: ['sessionId' => $sessionId]
			);
			return null;
		}

		// Sliding expiry: a session in use stays alive, one left idle for SESSION_TTL ends (#4478).
		$this->sessions()->set(key: $sessionId, value: $userId, ttl: self::SESSION_TTL);

		return (string)$userId;
	}//end validateSession()

	/**
	 * Destroy an MCP session
	 *
	 * @param string $sessionId Session ID to destroy
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-mcp-standard-protocol-endpoint-json-rpc-20
	 */
	public function destroySession(string $sessionId): void {
		$this->sessions()->remove(key: $sessionId);

		$this->logger->debug(
			message: '[MCP] Session destroyed',
			context: ['sessionId' => $sessionId]
		);
	}//end destroySession()
}//end class
