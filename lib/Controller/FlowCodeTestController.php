<?php

/**
 * Try a code step on sample items, before it is part of any flow.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-maker-tries-a-code-step-on-sample-items
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Flow\CodeRun;
use OCA\OpenRegister\Service\Flow\CodeRunFailedException;
use OCA\OpenRegister\Service\Flow\CodeRunnerClientInterface;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNode;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use UnexpectedValueException;

/**
 * `POST /api/flow-code/test`: run authored code once on sample items.
 *
 * The composer of a code step (OpenRegister's own flow editor, or a leaf app
 * such as buildiq that compiles to `openregister.code`) needs to show what a
 * script makes of a few items before the script is saved into a flow. The
 * single node run (`or-flow-run-node`) cannot do that: it runs a node of a
 * PUBLISHED flow against a STORED subject. This route runs nothing but the
 * code: the same validation as the node, the same runner call, no flow, no
 * run record, no write. The code never runs in the Nextcloud process.
 *
 * Who may: a caller holding `flow.code`, the right a flow save with a code
 * step already needs. Egress is always empty here: a try-out reaches no host.
 *
 * @spec openspec/changes/flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-maker-tries-a-code-step-on-sample-items
 */
class FlowCodeTestController extends Controller {

	/**
	 * At most this many sample items per try-out.
	 */
	public const MAX_ITEMS = 50;

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request The request.
	 * @param FlowAccessInterface       $access  The caller and their flow rights.
	 * @param CodeNode                  $node    The code node, for its validation.
	 * @param CodeRunnerClientInterface $runner  The flow-code-runner ExApp.
	 */
	public function __construct(
		IRequest $request,
		private readonly FlowAccessInterface $access,
		private readonly CodeNode $node,
		private readonly CodeRunnerClientInterface $runner,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Run the posted code on the posted sample items and return what it made of them.
	 *
	 * Body: `source`, optional `mode` (`perItem` or `allItems`), optional
	 * `timeoutMs` and `memoryMb` within the instance ceilings, and `items`,
	 * a list of plain objects. Answers 200 with `items`, `logs` and
	 * `durationMs`; 400 for an unusable body; 401 without a session; 403
	 * without `flow.code`; 422 when the code fails, with the runner's logs;
	 * 503 when the runner is absent, naming it.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-maker-tries-a-code-step-on-sample-items
	 */
	#[NoAdminRequired]
	public function test(): JSONResponse {
		$user = $this->access->currentUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Sign in to try a code step.'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->access->may(user: $user, action: CodeNode::RIGHT) === false) {
			return new JSONResponse(
				['error' => 'Trying a code step needs the right '.CodeNode::RIGHT.'.', 'right' => CodeNode::RIGHT],
				Http::STATUS_FORBIDDEN
			);
		}

		if ($this->runner->isAvailable() === false) {
			return new JSONResponse(
				[
					'error'  => 'A code step needs the '.CodeRunnerClientInterface::APP_ID.' ExApp, which is not installed or not answering.',
					'reason' => 'runner-unavailable',
					'app'    => CodeRunnerClientInterface::APP_ID,
				],
				Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		$items = $this->sampleItems();
		if ($items === null) {
			return new JSONResponse(
				['error' => 'items must be a list of at most '.self::MAX_ITEMS.' objects.'],
				Http::STATUS_BAD_REQUEST
			);
		}

		$config = $this->config();
		try {
			$this->node->validateConfig(config: $config);
		} catch (UnexpectedValueException $invalid) {
			return new JSONResponse(['error' => $invalid->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return $this->run(config: $config, items: $items);
	}//end test()

	/**
	 * Send the code and items to the runner.
	 *
	 * @param array             $config The validated config.
	 * @param array<int, array> $items  The input items, each `{json: {...}}`.
	 *
	 * @return JSONResponse The items the code returned, or its failure with logs.
	 */
	private function run(array $config, array $items): JSONResponse {
		try {
			$answer = $this->runner->run(
				new CodeRun(
					source: (string) $config['source'],
					mode: (string) $config['mode'],
					items: $items,
					timeoutMs: (int) $config['timeoutMs'],
					memoryMb: (int) $config['memoryMb'],
					egress: []
				)
			);
		} catch (CodeRunFailedException $failed) {
			return new JSONResponse(
				['error' => $failed->getMessage(), 'logs' => $failed->getLogs()],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		$outputs = [];
		foreach ($answer->items as $item) {
			$json = $item;
			if (is_array($item['json'] ?? null) === true) {
				$json = $item['json'];
			}

			$outputs[] = $json;
		}

		return new JSONResponse(['items' => $outputs, 'logs' => $answer->logs, 'durationMs' => $answer->durationMs]);
	}//end run()

	/**
	 * The code step config from the body, with the node's defaults filled in.
	 *
	 * @return array The config.
	 */
	private function config(): array {
		return [
			'language'  => $this->request->getParam('language', CodeNode::LANGUAGE),
			'source'    => $this->request->getParam('source', ''),
			'mode'      => $this->request->getParam('mode', 'perItem'),
			'timeoutMs' => $this->request->getParam('timeoutMs', CodeNode::DEFAULT_TIMEOUT_MS),
			'memoryMb'  => $this->request->getParam('memoryMb', CodeNode::DEFAULT_MEMORY_MB),
			'egress'    => [],
		];
	}//end config()

	/**
	 * The posted sample items as runner input, or null when unusable.
	 *
	 * @return array<int, array>|null Each item as `{json: {...}}`.
	 */
	private function sampleItems(): ?array {
		$items = $this->request->getParam('items', []);
		if (is_array($items) === false || array_is_list($items) === false || count($items) > self::MAX_ITEMS) {
			return null;
		}

		$inputs = [];
		foreach ($items as $item) {
			if (is_array($item) === false || ($item !== [] && array_is_list($item) === true)) {
				return null;
			}

			$inputs[] = ['json' => $item];
		}

		return $inputs;
	}//end sampleItems()
}//end class
