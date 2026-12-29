<?php

/**
 * The addresses and signing secrets of incoming-webhook flow triggers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The node carries only its address token, which is random and names nothing
 * about the flow. The secret never enters the flow document: it is kept
 * encrypted in app config under the token, so no read or export of a flow can
 * return it. A secret is generated when a node is first saved, or when the
 * save asks for `rotateSecret`, and only then is it handed back, once.
 * Rotating replaces the stored secret, so the old one is refused at once.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCP\IAppConfig;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;

/**
 * Stamps tokens, stores secrets encrypted and finds a trigger by its token.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
class FlowWebhookSecrets {

	/**
	 * App id.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * App config key prefix of a trigger's record, followed by its token.
	 *
	 * @var string
	 */
	private const KEY = 'flow_hook_';

	/**
	 * A token is this many hex characters.
	 *
	 * @var integer
	 */
	private const TOKEN_LENGTH = 32;

	/**
	 * The characters of a token.
	 *
	 * @var string
	 */
	private const HEX = '0123456789abcdef';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $appConfig Holds the encrypted secrets.
	 * @param ICrypto       $crypto    Encrypts and decrypts a secret.
	 * @param ISecureRandom $random    Draws tokens and secrets.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ICrypto $crypto,
		private readonly ISecureRandom $random,
	) {
	}//end __construct()

	/**
	 * Before a save: give every webhook node a token, drop anything secret-shaped
	 * a request sent, and take the rotation asks off the document.
	 *
	 * @param Flow $flow The flow about to be saved.
	 *
	 * @return list<string> The ids of the nodes whose secret is to be rotated.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function stamp(Flow $flow): array {
		$nodes = ($flow->getNodes() ?? []);
		$rotate = self::rotationAsks(nodes: $nodes);
		$stamped = $this->stampedNodes(nodes: $nodes, flowId: (string)$flow->getUuid());
		if ($stamped !== $nodes) {
			$flow->setNodes($stamped);
		}

		return $rotate;
	}//end stamp()

	/**
	 * After a save: store a secret for every webhook node that has none or is
	 * being rotated, and hand back the new ones, once.
	 *
	 * @param Flow         $flow   The saved flow.
	 * @param list<string> $rotate The nodes whose secret is replaced.
	 *
	 * @return array<string, array{address: string, secret: string}> The new secrets by node id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#scenario-the-secret-is-shown-once-and-can-be-rotated
	 */
	public function provision(Flow $flow, array $rotate=[]): array {
		$issued = [];
		foreach (self::webhookTokens(flow: $flow) as $nodeId => $token) {
			$owner = ['flow' => (string)$flow->getUuid(), 'node' => $nodeId];
			// Never overwrite the record of another trigger: its address and
			// secret stay its own. stamp() re-issues such a token before the
			// save, so this only guards a save that skipped it.
			if ($this->heldElsewhere(token: $token, owner: $owner) === false
				&& (in_array($nodeId, $rotate, true) === true || $this->holdsOwnSecret(token: $token, owner: $owner) === false)
			) {
				$issued[$nodeId] = $this->issue(token: $token, owner: $owner);
			}
		}

		return $issued;
	}//end provision()

	/**
	 * The trigger a token addresses, with its secret in clear, or null.
	 *
	 * @param string $token The address token.
	 *
	 * @return array{flow: string, node: string, secret: string}|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	public function find(string $token): ?array {
		if (self::isToken(token: $token) === false) {
			return null;
		}

		$record = ($this->storedRecord(token: $token) ?? []);
		$secret = $this->decryptedSecret(sealed: ($record['secret'] ?? null));
		if ($secret === null) {
			return null;
		}

		return ['flow' => (string)($record['flow'] ?? ''), 'node' => (string)($record['node'] ?? ''), 'secret' => $secret];
	}//end find()

	/**
	 * The path a token's calls are posted to.
	 *
	 * @param string $token The address token.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 * @spec openspec/changes/archive/2026-11-30-server-hands-out-versioned-paths/tasks.md
	 */
	public static function address(string $token): string {
		return '/index.php/apps/openregister/api/v1/flows/hooks/' . $token;
	}//end address()

	/**
	 * The ids of the webhook nodes whose save asks for a new secret.
	 *
	 * @param array<int|string, mixed> $nodes The nodes of the flow.
	 *
	 * @return list<string>
	 */
	private static function rotationAsks(array $nodes): array {
		$rotate = [];
		foreach ($nodes as $node) {
			if (self::isWebhookNode(node: $node) === true && (((array)($node['config'] ?? []))['rotateSecret'] ?? false) === true) {
				$rotate[] = (string)$node['id'];
			}
		}

		return $rotate;
	}//end rotationAsks()

	/**
	 * The nodes with every webhook node's config stamped, each token unique.
	 *
	 * A token already held by another trigger (a node copied from another
	 * flow, or duplicated within this one) gets a fresh one: the address
	 * belongs to the trigger it was issued to, and taking it over would
	 * silently break that trigger.
	 *
	 * @param array<int|string, mixed> $nodes  The nodes of the flow.
	 * @param string                   $flowId The uuid of the flow being saved.
	 *
	 * @return array<int|string, mixed> The nodes, a config replaced only where it changed.
	 */
	private function stampedNodes(array $nodes, string $flowId): array {
		$seen = [];
		foreach ($nodes as $index => $node) {
			if (self::isWebhookNode(node: $node) === false) {
				continue;
			}

			$config = $this->unseenToken(config: $this->stampedConfig(node: $node, flowId: $flowId), seen: $seen);
			$seen[$config['token']] = true;
			if ($config !== ($node['config'] ?? null)) {
				$nodes[$index]['config'] = $config;
			}
		}

		return $nodes;
	}//end stampedNodes()

	/**
	 * Give a stamped config a fresh token when another node of the flow already carries its token.
	 *
	 * @param array               $config The stamped config.
	 * @param array<string, true> $seen   The tokens the flow's earlier webhook nodes carry.
	 *
	 * @return array The config, with a token no earlier node carries.
	 */
	private function unseenToken(array $config, array $seen): array {
		if (isset($seen[$config['token']]) === true) {
			$config['token'] = $this->newToken();
		}

		return $config;
	}//end unseenToken()

	/**
	 * A webhook node's config without anything secret-shaped or a rotation ask,
	 * with a token that is well-formed and not held by another trigger.
	 *
	 * @param array<string, mixed> $node   The webhook node.
	 * @param string               $flowId The uuid of the flow being saved.
	 *
	 * @return array<string, mixed> The config, `token` always set.
	 */
	private function stampedConfig(array $node, string $flowId): array {
		$config = (array)($node['config'] ?? []);
		unset($config['rotateSecret'], $config['secret'], $config['secretEncrypted']);
		$token = (string)($config['token'] ?? '');
		$owner = ['flow' => $flowId, 'node' => (string)$node['id']];
		if (self::isToken(token: $token) === false || $this->heldElsewhere(token: $token, owner: $owner) === true) {
			$config['token'] = $this->newToken();
		}

		return $config;
	}//end stampedConfig()

	/**
	 * A fresh random token.
	 *
	 * @return string
	 */
	private function newToken(): string {
		return $this->random->generate(self::TOKEN_LENGTH, self::HEX);
	}//end newToken()

	/**
	 * Whether a text has the shape of a token.
	 *
	 * @param string $token The text.
	 *
	 * @return bool
	 */
	private static function isToken(string $token): bool {
		return preg_match('/^[0-9a-f]{' . self::TOKEN_LENGTH . '}$/D', $token) === 1;
	}//end isToken()

	/**
	 * The node id and token of every webhook node that carries a token.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return \Generator<string, string> Token by node id.
	 */
	private static function webhookTokens(Flow $flow): \Generator {
		foreach (($flow->getNodes() ?? []) as $node) {
			if (self::isWebhookNode(node: $node) === false) {
				continue;
			}

			$token = (string)($node['config']['token'] ?? '');
			if ($token !== '') {
				yield (string)$node['id'] => $token;
			}
		}
	}//end webhookTokens()

	/**
	 * Whether the token's stored record is this trigger's own, with a readable secret.
	 *
	 * @param string                           $token The address token.
	 * @param array{flow: string, node: string} $owner The flow and node carrying the token.
	 *
	 * @return bool
	 */
	private function holdsOwnSecret(string $token, array $owner): bool {
		$known = $this->find(token: $token);

		return ($known !== null && $known['flow'] === $owner['flow'] && $known['node'] === $owner['node']);
	}//end holdsOwnSecret()

	/**
	 * Draw a secret, store it encrypted under the token and hand it back with its address.
	 *
	 * @param string                           $token The address token.
	 * @param array{flow: string, node: string} $owner The flow and node carrying the token.
	 *
	 * @return array{address: string, secret: string}
	 */
	private function issue(string $token, array $owner): array {
		$secret = $this->random->generate(48, ISecureRandom::CHAR_ALPHANUMERIC);
		$record = ($owner + ['secret' => $this->crypto->encrypt($secret)]);
		$this->appConfig->setValueString(self::APP_ID, self::KEY . $token, (string)json_encode($record), sensitive: true);

		return ['address' => self::address(token: $token), 'secret' => $secret];
	}//end issue()

	/**
	 * The record stored under a token, or null when there is none.
	 *
	 * @param string $token The address token.
	 *
	 * @return array<string, mixed>|null
	 */
	private function storedRecord(string $token): ?array {
		$record = json_decode($this->appConfig->getValueString(self::APP_ID, self::KEY . $token, ''), true);

		if (is_array($record) === false) {
			return null;
		}

		return $record;
	}//end storedRecord()

	/**
	 * A stored secret in clear, or null when it is missing or cannot be decrypted.
	 *
	 * @param mixed $sealed The encrypted secret of a record.
	 *
	 * @return string|null
	 */
	private function decryptedSecret(mixed $sealed): ?string {
		if (is_string($sealed) === false) {
			return null;
		}

		try {
			return $this->crypto->decrypt($sealed);
		} catch (\Throwable $e) {
			return null;
		}
	}//end decryptedSecret()

	/**
	 * Whether a token is stored for a trigger other than this flow's node.
	 *
	 * Reads the record's owner without decrypting its secret, so a record whose
	 * secret cannot be read still counts as held.
	 *
	 * @param string                           $token The address token.
	 * @param array{flow: string, node: string} $owner The flow and node carrying the token.
	 *
	 * @return bool
	 */
	private function heldElsewhere(string $token, array $owner): bool {
		$record = $this->storedRecord(token: $token);
		if ($record === null) {
			return false;
		}

		return (string)($record['flow'] ?? '') !== $owner['flow'] || (string)($record['node'] ?? '') !== $owner['node'];
	}//end heldElsewhere()

	/**
	 * Whether a node is an incoming-webhook trigger with an id.
	 *
	 * @param mixed $node A node of the flow.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowWebhookTokens is a stateless helper of pure functions.
	 */
	private static function isWebhookNode(mixed $node): bool {
		return FlowWebhookTokens::isWebhookNode(node: $node);
	}//end isWebhookNode()
}//end class
