<?php

/**
 * An entry point: another system starts this flow with a signed call.
 *
 * Saving the node gives it a random address token (`POST
 * /api/flows/hooks/{token}`) and a signing secret, which
 * {@see \OCA\OpenRegister\Service\Flow\FlowWebhookSecrets} stores encrypted,
 * outside the flow, and the save answer carries once. The node itself names
 * only the account its runs act as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowWebhookResponse;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCP\IUserManager;

/**
 * The incoming-webhook trigger node.
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
class TriggerWebhookNode extends TriggerNodeBase implements TriggerWebhookNodeInterface, IFlowNodeConfigForm {

	/**
	 * The node type.
	 *
	 * @var string
	 */
	public const TYPE = 'openregister.trigger-webhook';

	/**
	 * The caller signs the body with the trigger's secret (HMAC-SHA256). The default.
	 */
	public const AUTH_SIGNATURE = WebhookAuthentication::DEFAULT;

	/**
	 * The caller sends the trigger's secret itself in a header.
	 */
	public const AUTH_SECRET = 'secret';

	/**
	 * Anyone who knows the address may call. Only ever by choosing it.
	 */
	public const AUTH_NONE = 'none';

	/**
	 * The methods a trigger may declare.
	 */
	public const AUTH_METHODS = [self::AUTH_SIGNATURE, self::AUTH_SECRET, self::AUTH_NONE];

	/**
	 * Constructor.
	 *
	 * @param FlowNodePresentation $presentation Translations and image paths.
	 * @param IUserManager         $userManager  Checks the acting identity exists.
	 */
	public function __construct(
		FlowNodePresentation $presentation,
		private readonly IUserManager $userManager,
	) {
		parent::__construct(l10n: $presentation->l10n, urls: $presentation->urls);
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The name in the palette.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('When another system calls');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Start the flow when another system posts a signed call to the flow\'s own address. '
				. 'The call\'s JSON body is the run\'s input.'
		);
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/share.svg');
	}//end getIcon()

	/**
	 * The config keys this node reads; `token` is server-written.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	#[\Override]
	public function configKeys(): array {
		return ['runAs', 'token', 'rotateSecret', 'authentication', FlowWebhookResponse::KEY];
	}//end configKeys()

	/**
	 * The config form.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
	 */
	#[\Override]
	public function configForm(): array {
		return [$this->runAsField(), $this->authenticationField(), $this->rotateSecretField()];
	}//end configForm()

	/**
	 * The form field naming the account the runs act as.
	 *
	 * @return array<string, mixed>
	 */
	private function runAsField(): array {
		return [
			'key' => 'runAs',
			'label' => $this->l10n->t('Run as user'),
			'type' => 'text',
			'help' => $this->l10n->t('The account the runs act as. The caller has no account here, and the flow\'s author is never used in its place.'),
			'required' => true,
		];
	}//end runAsField()

	/**
	 * The form field choosing how the caller proves itself.
	 *
	 * @return array<string, mixed>
	 */
	private function authenticationField(): array {
		return [
			'key' => 'authentication',
			'label' => $this->l10n->t('How the caller proves itself'),
			'type' => 'select',
			'options' => [
				['value' => self::AUTH_SIGNATURE, 'label' => $this->l10n->t('Signs the body with the secret')],
				['value' => self::AUTH_SECRET, 'label' => $this->l10n->t('Sends the secret in a header')],
				['value' => self::AUTH_NONE, 'label' => $this->l10n->t('No proof: anyone with the address')],
			],
			'help' => $this->l10n->t('Empty means the body is signed. A call that fails the check starts no run.'),
		];
	}//end authenticationField()

	/**
	 * The form field asking for a new signing secret on save.
	 *
	 * @return array<string, mixed>
	 */
	private function rotateSecretField(): array {
		return [
			'key' => 'rotateSecret',
			'label' => $this->l10n->t('Rotate the signing secret on save'),
			'type' => 'boolean',
			'help' => $this->l10n->t('A new secret is shown once; calls signed with the old one are refused straight away.'),
		];
	}//end rotateSecretField()

	/**
	 * The method a trigger's config declares: `signature` when it declares none,
	 * otherwise exactly what it says, so an unknown value stays unknown and is
	 * refused rather than read as `none`.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return mixed The declared method.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-authenticates-its-caller
	 */
	public static function authenticationOf(array $config): mixed {
		return WebhookAuthentication::of(config: $config);
	}//end authenticationOf()

	/**
	 * Refuse a config that could never run as written.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it names no existing acting identity, an unknown authentication method or a malformed response.
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#requirement-an-incoming-webhook-trigger-starts-a-flow-from-a-signed-call-by-another-system
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$runAs = $this->declaredRunAs(config: $config);
		$this->assertKnownAuthentication(config: $config);

		$response = FlowWebhookResponse::declared(config: $config);
		if ($response !== null) {
			FlowWebhookResponse::check(response: $response);
		}

		if ($this->userManager->get($runAs) === null) {
			throw new InvalidArgumentException(
				sprintf('The incoming-webhook trigger\'s "runAs" names "%s", which is not an existing user account.', $runAs)
			);
		}
	}//end validateConfig()

	/**
	 * The trimmed `runAs` of a config, refused when it is empty.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return string The declared acting identity.
	 *
	 * @throws InvalidArgumentException When it names no acting identity.
	 */
	private function declaredRunAs(array $config): string {
		$runAs = trim((string)($config['runAs'] ?? ''));
		if ($runAs === '') {
			throw new InvalidArgumentException(
				'An incoming-webhook trigger must carry a "runAs" naming the user its runs act as. The caller has no account here, '
				. 'and the flow\'s owner is not used as a fallback.'
			);
		}

		return $runAs;
	}//end declaredRunAs()

	/**
	 * Refuse an authentication method that is not one of {@see AUTH_METHODS}.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the declared method is unknown.
	 */
	private function assertKnownAuthentication(array $config): void {
		$method = self::authenticationOf(config: $config);
		if (in_array($method, self::AUTH_METHODS, true) === true) {
			return;
		}

		throw new InvalidArgumentException(
			sprintf(
				'The incoming-webhook trigger\'s "authentication" is "%s"; it must be one of %s.',
				self::nameOf(value: $method),
				implode(', ', self::AUTH_METHODS)
			)
		);
	}//end assertKnownAuthentication()

	/**
	 * How a declared value is named in a refusal: itself when scalar, its type otherwise.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return string The name.
	 */
	private static function nameOf(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return gettype($value);
	}//end nameOf()
}//end class
