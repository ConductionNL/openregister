<?php

/**
 * OpenRegister Chat Response Generation Handler
 *
 * Handler for generating LLM responses using configured providers.
 * Supports OpenAI, Fireworks AI, and Ollama with function calling.
 *
 * Streaming-mode outcome (orchestrator §1 + streaming follow-up §2):
 * dual-mode. When the caller passes a `StreamYieldChannel` AND the
 * configured provider's chat instance exposes `generateStreamOfText`,
 * we call `generateChatStream($messages)` and iterate its PSR-7
 * stream, forwarding each chunk to `$channel->emitToken()`. When no
 * channel is supplied (the existing `POST /api/chat/send` path,
 * background workers) we keep the blocking `generateChat()` call
 * exactly as before — that branch is load-bearing for the
 * non-streaming endpoint and must not regress.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Chat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

namespace OCA\OpenRegister\Mcp\Service\Chat;

use Exception;
use LLPhant\Chat\Message as LLPhantMessage;
use LLPhant\Chat\OllamaChat;
use LLPhant\Chat\OpenAIChat;
use LLPhant\Exception\MissingFeatureException;
use LLPhant\OllamaConfig;
use LLPhant\OpenAIConfig;
use OCA\OpenRegister\Kernel\Contracts\ChatStreamChannelInterface;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Mcp\Tool\StreamingToolInstanceWrapper;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Kernel\Contracts\Value\ChatMessageRequest;

/**
 * ResponseGenerationHandler
 *
 * Handles LLM response generation for chat using various providers.
 * Manages provider configuration, API calls, and function/tool execution.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Chat
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   This class is a multi-provider LLM router that
 *   must reference OpenAI, Ollama, and Fireworks config/chat classes plus the streaming
 *   infrastructure (StreamYieldChannel, StreamingToolInstanceWrapper, MissingFeatureException).
 *   Splitting into one class per provider would be the clean long-term solution; for now all
 *   13 imported types are genuinely load-bearing and cannot be consolidated without an
 *   architectural refactor tracked as a separate ADR task.
 */
class ResponseGenerationHandler {

	/**
	 * Token/latency usage from the last generateResponse() call, for per-run cost recording
	 * (run-analytics). Populated from the LLPhant chat instance; empty when the provider
	 * does not expose usage. Keys: promptTokens, completionTokens, totalDurationMs, llmSeconds.
	 *
	 * @var array<string, int|float>
	 */
	public array $lastUsage = [];

	/**
	 * Constructor
	 *
	 * @param AppSettingsInterface $settingsService Settings service for LLM config.
	 * @param ToolManagementHandler $toolHandler Tool management handler.
	 * @param LoggerInterface $logger Logger.
	 * @param DependencyBreakerInterface|null $breakers The dependency breakers; null leaves the provider unguarded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function __construct(
		private readonly AppSettingsInterface $settingsService,
		private readonly ToolManagementHandler $toolHandler,
		private readonly LoggerInterface $logger,
		private readonly ?DependencyBreakerInterface $breakers = null,
	) {
	}//end __construct()

	/**
	 * Generate response using configured LLM provider
	 *
	 * This method handles the complete LLM response generation process including:
	 * - Provider configuration (OpenAI, Fireworks AI, Ollama)
	 * - Tool/function calling setup
	 * - Message history management
	 * - Context injection
	 * - API communication
	 *
	 * When `$channel` is non-null AND the active provider's chat instance
	 * exposes `generateStreamOfText` we invoke the streaming surface and
	 * forward each token chunk through `$channel->emitToken()`. On
	 * `LLPhant\Exception\MissingFeatureException` we fall through to the
	 * blocking call so providers that advertise streaming but fail at
	 * runtime degrade gracefully (contract's non-streaming-provider clause).
	 *
	 * @param ChatMessageRequest $request        The turn: the user's message, the selected tools,
	 *                                           the streaming channel (when supplied the handler
	 *                                           attempts the LLPhant streaming surface and forwards
	 *                                           token / tool-call / tool-result events to it; when
	 *                                           null it runs in legacy blocking mode, load-bearing
	 *                                           for `POST /api/chat/send`) and the Conduction AI
	 *                                           context overrides (provider/model hints).
	 * @param ReplyGrounding     $grounding      The RAG context, the earlier messages (LLPhantMessage
	 *                                           objects) and the agent configuration.
	 *
	 * @return string Generated response text
	 *
	 * @throws \Exception If LLM provider is not configured or API call fails
	 *
	 * @psalm-return string
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	public function generateResponse(ChatMessageRequest $request, ReplyGrounding $grounding): string {
		return $this->respond(
			turn: [
				'userMessage' => $request->userMessage,
				'context' => $grounding->context,
				'agent' => $grounding->agent,
				'selectedTools' => $request->selectedTools,
				'channel' => $request->channel,
				'cnAiContext' => $request->cnAiContext,
			],
			messageHistory: $grounding->messageHistory
		);
	}//end generateResponse()

	/**
	 * Generate the response to one turn: load the tools, build the conversation and run the chat.
	 *
	 * @param array $turn           The user's message, the RAG context, the agent, the selected tools,
	 *                              the streaming channel and the app context.
	 * @param array $messageHistory Array of LLPhantMessage objects.
	 *
	 * @return string Generated response text
	 *
	 * @throws \Exception If LLM provider is not configured or API call fails
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function respond(array $turn, array $messageHistory): string {
		$run = $this->prepareRun(turn: $turn, messageHistory: $messageHistory);

		try {
			return $this->generateWithProvider(
				request: $this->chatRequest(run: $run),
				timings: ['start' => $run->startTime, 'tools' => $run->toolsTime]
			);
		} catch (DependencyRefusalInterface $e) {
			// An open `llm` breaker: left as is, so the middleware answers 503.
			throw $e;
		} catch (Exception $e) {
			throw $this->generationFailure(run: $run, error: $e);
		}
	}//end respond()

	/**
	 * Start a run: its clock, the log line, the agent's tools, the LLM settings and the chat provider.
	 *
	 * @param array $turn           The turn's agent, user message, context, app context, tools and channel.
	 * @param array $messageHistory The conversation so far.
	 *
	 * @return ResponseRun The prepared run.
	 *
	 * @throws Exception When no chat provider is configured.
	 */
	private function prepareRun(array $turn, array $messageHistory): ResponseRun {
		$run = new ResponseRun(turn: $turn, messageHistory: $messageHistory);
		$run->startTime = microtime(true);

		$this->logGenerating(run: $run);
		$this->loadTools(run: $run);

		$run->llmConfig = $this->settingsService->getLLMSettingsOnly();
		$run->provider = $this->chatProvider(llmConfig: $run->llmConfig, hasTools: empty($run->tools) === false);

		return $run;
	}//end prepareRun()

	/**
	 * Log the start of a response generation with the sizes of its inputs.
	 *
	 * @param ResponseRun $run The response generation.
	 *
	 * @return void
	 */
	private function logGenerating(ResponseRun $run): void {
		$this->logger->info(
			message: '[ResponseGenerationHandler] Generating response',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'messageLength' => strlen($run->turn['userMessage']),
				'contextLength' => strlen($run->turn['context']['text']),
				'historyCount' => count($run->messageHistory),
				'selectedTools' => count($run->turn['selectedTools']),
			]
		);
	}//end logGenerating()

	/**
	 * Load the agent's enabled tools, filtered by the selected tools, and time it.
	 *
	 * @param ResponseRun $run The response generation; receives the tools and the time taken.
	 *
	 * @return void
	 */
	private function loadTools(ResponseRun $run): void {
		$toolsStartTime = microtime(true);
		$run->tools = $this->agentTools(agent: $run->turn['agent'], selectedTools: $run->turn['selectedTools']);
		$run->toolsTime = microtime(true) - $toolsStartTime;
	}//end loadTools()

	/**
	 * The chat request: provider, provider config, full conversation, tools and streaming channel.
	 *
	 * @param ResponseRun $run The response generation.
	 *
	 * @return array
	 */
	private function chatRequest(ResponseRun $run): array {
		$turn = $run->turn;

		return [
			'provider' => $run->provider,
			'config' => $this->buildChatConfig(llmConfig: $run->llmConfig, agent: $turn['agent']),
			'messageHistory' => $this->conversation(
				messageHistory: $run->messageHistory,
				turn: array_intersect_key($turn, array_flip(['agent', 'userMessage', 'context', 'cnAiContext']))
			),
			'tools' => $run->tools,
			'channel' => $turn['channel'],
		];
	}//end chatRequest()

	/**
	 * Log a failed generation and wrap the failure.
	 *
	 * @param ResponseRun $run   The response generation.
	 * @param Exception   $error The failure.
	 *
	 * @return Exception The exception to throw.
	 */
	private function generationFailure(ResponseRun $run, Exception $error): Exception {
		$this->logger->error(
			message: '[ResponseGenerationHandler] Failed to generate response',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'provider' => $run->provider ?? 'unknown',
				'error' => $error->getMessage(),
			]
		);
		return new Exception('Failed to generate response: ' . $error->getMessage(), $error->getCode(), $error);
	}//end generationFailure()

	/**
	 * Put the system prompt before the history and the user's message after it.
	 *
	 * The system prompt is the agent's prompt or the default, then the app
	 * context and the retrieved RAG context.
	 *
	 * @param array $messageHistory Array of LLPhantMessage objects.
	 * @param array $turn           The agent, the user's message, the RAG context and the app context.
	 *
	 * @return array The full conversation as LLPhantMessage objects.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LLPhantMessage factory methods are standard LLPhant pattern
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function conversation(array $messageHistory, array $turn): array {
		$systemPrompt = ($turn['agent']?->getPrompt() ?? 'You are a helpful AI assistant that helps users find and understand their data.');
		$systemPrompt .= $this->appContextPrompt(cnAiContext: $turn['cnAiContext']);
		$systemPrompt .= $this->ragContextPrompt(contextText: $turn['context']['text']);
		array_unshift($messageHistory, LLPhantMessage::system($systemPrompt));
		$messageHistory[] = LLPhantMessage::user($turn['userMessage']);
		return $messageHistory;
	}//end conversation()

	/**
	 * Run the chat, log its performance and record its usage.
	 *
	 * Only OllamaChat accumulates token usage today; other providers leave it
	 * empty. The usage is exposed for per-run cost recording (run-analytics).
	 *
	 * @param array                $request Provider, config, conversation, tools and channel.
	 * @param array<string, float> $timings The start time and the tool loading time.
	 *
	 * @return string The generated response.
	 *
	 * @throws Exception When the API call fails.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function generateWithProvider(array $request, array $timings): string {
		$request['functions'] = $this->functionsFor(tools: $request['tools']);

		$llmStartTime = microtime(true);
		$result = $this->runChat(request: $request);
		$llmTime = microtime(true) - $llmStartTime;

		$this->logPerformance(
			request: $request + ['response' => $result['response']],
			timings: ['total' => microtime(true) - $timings['start'], 'tools' => $timings['tools'], 'llm' => $llmTime]
		);

		$this->recordUsage(chat: $result['chat'], llmTime: $llmTime);
		return $result['response'];
	}//end generateWithProvider()

	/**
	 * The function definitions of the agent's tools, none without tools.
	 *
	 * @param array $tools The agent's tools.
	 *
	 * @return array The function definitions.
	 */
	private function functionsFor(array $tools): array {
		if (empty($tools) === true) {
			return [];
		}

		return $this->toolHandler->convertToolsToFunctions($tools);
	}//end functionsFor()

	/**
	 * Keep the usage of the last call: the token counts an Ollama chat reports, and the LLM time.
	 *
	 * @param mixed $chat    The chat that answered.
	 * @param float $llmTime The seconds the LLM took.
	 *
	 * @return void
	 */
	private function recordUsage(mixed $chat, float $llmTime): void {
		$this->lastUsage = [];
		if ($chat instanceof OllamaChat) {
			$this->lastUsage = $chat->lastUsage;
		}

		$this->lastUsage['llmSeconds'] = round($llmTime, 2);
	}//end recordUsage()

	/**
	 * The agent's enabled tools, filtered by the selected tools.
	 *
	 * @param Agent|null $agent         Agent configuration.
	 * @param array      $selectedTools Tools selected for this request.
	 *
	 * @return array The tools.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function agentTools(?Agent $agent, array $selectedTools): array {
		$tools = $this->toolHandler->getAgentTools(agent: $agent, selectedTools: $selectedTools);
		if (empty($tools) === false) {
			$this->logger->info(
				message: '[ResponseGenerationHandler] Agent has tools enabled',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'toolCount' => count($tools),
					'tools' => array_map(fn ($tool) => $tool->getName(), $tools),
				]
			);
		}

		return $tools;
	}//end agentTools()

	/**
	 * The configured chat provider.
	 *
	 * @param array $llmConfig The LLM settings.
	 * @param bool  $hasTools  Whether the agent has tools enabled, for the log.
	 *
	 * @return mixed The chat provider.
	 *
	 * @throws Exception When no chat provider is configured (code 503).
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function chatProvider(array $llmConfig, bool $hasTools): mixed {
		$chatProvider = $llmConfig['chatProvider'] ?? null;
		if (empty($chatProvider) === true) {
			throw new Exception(
				'Chat provider is not configured. Please configure OpenAI, Fireworks AI, or Ollama in settings.',
				503
			);
		}

		$this->logger->info(
			message: '[ResponseGenerationHandler] Using chat provider',
			context: ['file' => __FILE__, 'line' => __LINE__, 'provider' => $chatProvider, 'llmConfig' => $llmConfig, 'hasTools' => $hasTools]
		);
		return $chatProvider;
	}//end chatProvider()

	/**
	 * Build the LLPhant configuration for the chat provider.
	 *
	 * Ollama uses its own native config and chat class; OpenAI and Fireworks
	 * (an OpenAI-compatible API) use OpenAIConfig.
	 *
	 * @param array      $llmConfig The LLM settings.
	 * @param Agent|null $agent     Agent configuration, for its model and temperature.
	 *
	 * @return OllamaConfig|OpenAIConfig The provider configuration.
	 *
	 * @throws Exception When the provider is unsupported or misses its URL or API key.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function buildChatConfig(array $llmConfig, ?Agent $agent): OllamaConfig|OpenAIConfig {
		$chatProvider = $llmConfig['chatProvider'];
		$config = match ($chatProvider) {
			'ollama' => $this->ollamaConfig(ollamaConfig: ($llmConfig['ollamaConfig'] ?? []), agent: $agent),
			'openai' => $this->openAIConfig(openaiConfig: ($llmConfig['openaiConfig'] ?? []), agent: $agent),
			'fireworks' => $this->fireworksConfig(fireworksConfig: ($llmConfig['fireworksConfig'] ?? []), agent: $agent),
			default => throw new Exception("Unsupported chat provider: {$chatProvider}"),
		};

		// Through modelOptions, NOT a property: the chat classes read
		// $config->modelOptions and send it as the API arguments, and nothing
		// in LLPhant reads a temperature property.
		if ($agent?->getTemperature() !== null) {
			$config->modelOptions['temperature'] = $agent->getTemperature();
		}

		return $config;
	}//end buildChatConfig()

	/**
	 * Build the native Ollama configuration.
	 *
	 * @param array      $ollamaConfig The Ollama settings.
	 * @param Agent|null $agent        Agent configuration, for its model.
	 *
	 * @return OllamaConfig The configuration.
	 *
	 * @throws Exception When the Ollama URL is not configured.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function ollamaConfig(array $ollamaConfig, ?Agent $agent): OllamaConfig {
		if (empty($ollamaConfig['url']) === true) {
			throw new Exception('Ollama URL is not configured');
		}

		$config = new OllamaConfig();
		$config->url = rtrim($ollamaConfig['url'], '/') . '/api/';
		$config->model = $this->chatModel(agent: $agent, default: ($ollamaConfig['chatModel'] ?? 'llama2'));
		return $config;
	}//end ollamaConfig()

	/**
	 * Build the OpenAI configuration.
	 *
	 * LLPhant has no organization support of any kind, so no organization id is set.
	 *
	 * @param array      $openaiConfig The OpenAI settings.
	 * @param Agent|null $agent        Agent configuration, for its model.
	 *
	 * @return OpenAIConfig The configuration.
	 *
	 * @throws Exception When the OpenAI API key is not configured.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function openAIConfig(array $openaiConfig, ?Agent $agent): OpenAIConfig {
		$config = new OpenAIConfig();
		if (empty($openaiConfig['apiKey']) === true) {
			throw new Exception('OpenAI API key is not configured', 503);
		}

		$config->apiKey = $openaiConfig['apiKey'];
		$config->model = $this->chatModel(agent: $agent, default: ($openaiConfig['chatModel'] ?? 'gpt-4o-mini'));
		return $config;
	}//end openAIConfig()

	/**
	 * Build the configuration for the OpenAI-compatible Fireworks AI API.
	 *
	 * @param array      $fireworksConfig The Fireworks settings.
	 * @param Agent|null $agent           Agent configuration, for its model.
	 *
	 * @return OpenAIConfig The configuration, with the base URL ending in /v1.
	 *
	 * @throws Exception When the Fireworks API key is not configured.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function fireworksConfig(array $fireworksConfig, ?Agent $agent): OpenAIConfig {
		$config = new OpenAIConfig();
		if (empty($fireworksConfig['apiKey']) === true) {
			throw new Exception('Fireworks AI API key is not configured', 503);
		}

		$config->apiKey = $fireworksConfig['apiKey'];
		$config->model = $this->chatModel(
			agent: $agent,
			default: ($fireworksConfig['chatModel'] ?? 'accounts/fireworks/models/llama-v3p1-8b-instruct')
		);

		$config->url = FireworksBaseUrl::of(fireworksConfig: $fireworksConfig);
		return $config;
	}//end fireworksConfig()

	/**
	 * The agent's model when it has one, otherwise the configured model.
	 *
	 * @param Agent|null $agent   Agent configuration.
	 * @param mixed      $default The model from the provider settings.
	 *
	 * @return mixed The model to use.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function chatModel(?Agent $agent, mixed $default): mixed {
		$agentModel = $agent?->getModel();
		if (empty($agentModel) === false) {
			return $agentModel;
		}

		return $default;
	}//end chatModel()

	/**
	 * Render the CnAiContext snapshot the widget sends with each message for the system prompt.
	 *
	 * Without it the LLM has no idea which app the user is in, and calls
	 * another app's tools. The snapshot is small and free-form (typically
	 * {app, slug, view, objectId}); it is rendered as a bullet list so the
	 * model can quote individual fields.
	 *
	 * @param array $cnAiContext The app context snapshot.
	 *
	 * @return string The prompt section, or an empty string without a snapshot.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function appContextPrompt(array $cnAiContext): string {
		if (empty($cnAiContext) === true) {
			return '';
		}

		$prompt = "\n\nCURRENT APP CONTEXT (this is where the user is RIGHT NOW — prefer tools that match this app):\n";
		foreach ($cnAiContext as $key => $value) {
			if (is_scalar($value) === true) {
				$prompt .= "- {$key}: " . (string)$value . "\n";
				continue;
			}

			$prompt .= "- {$key}: " . json_encode($value, JSON_UNESCAPED_SLASHES) . "\n";
		}

		return $prompt;
	}//end appContextPrompt()

	/**
	 * Render the retrieved RAG context for the system prompt.
	 *
	 * @param mixed $contextText The retrieved context text.
	 *
	 * @return string The prompt section, or an empty string without context.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function ragContextPrompt(mixed $contextText): string {
		if (empty($contextText) === true) {
			return '';
		}

		$prompt = "\n\nUse the following context to answer the user's question:\n\n";
		$prompt .= "CONTEXT:\n" . $contextText . "\n\n";
		$prompt .= "If the context doesn't contain relevant information, say so honestly. ";
		return $prompt . 'Always cite which sources you used when answering.';
	}//end ragContextPrompt()

	/**
	 * Send the conversation to the provider's chat client.
	 *
	 * Ollama runs through OllamaChat; OpenAI and the OpenAI-compatible Fireworks
	 * API run through OpenAIChat (OpenAIChat::__construct() type-errors when
	 * given an OllamaConfig). While the `llm` breaker is open no chat client is
	 * built and nothing is sent: the call is refused at once (design D-3).
	 *
	 * @param array $request Provider, config, message history, tools, functions and channel.
	 *
	 * @return array{response: string, chat: OpenAIChat|OllamaChat} The response and the chat client used.
	 *
	 * @throws Exception When the API call fails.
	 * @throws DependencyRefusalInterface While the `llm` breaker is open.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	private function runChat(array $request): array {
		$chatWith = function () use ($request): array {
			$chat = match ($request['provider']) {
				'ollama' => new OllamaChat($request['config']),
				default => new OpenAIChat($request['config']),
			};

			return ['response' => $this->invokeChatWithTools(chat: $chat, request: $request), 'chat' => $chat];
		};

		$breaker = $this->breakers;
		if ($breaker === null) {
			return $chatWith();
		}

		return $breaker->call(key: $breaker->llmKey(), call: $chatWith);
	}//end runChat()

	/**
	 * Register the request's functions as tools on the chat client and invoke it.
	 *
	 * @param OpenAIChat|OllamaChat $chat    The chat client.
	 * @param array                 $request Provider, message history, tools, functions and channel.
	 *
	 * @return string The assistant's textual response.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function invokeChatWithTools(OpenAIChat|OllamaChat $chat, array $request): string {
		if (empty($request['functions']) === false) {
			$functionInfoObjects = $this->toolHandler->convertFunctionsToFunctionInfo(
				functions: $request['functions'],
				tools: $request['tools']
			);
			$chat->setTools(
				$this->wrapToolsForStreaming(functionInfoObjects: $functionInfoObjects, channel: $request['channel'])
			);
		}

		return $this->invokeChat(chat: $chat, request: $request);
	}//end invokeChatWithTools()

	/**
	 * Log the provider, model, response length and timings of a generated response.
	 *
	 * @param array                $request The chat request with the response.
	 * @param array<string, float> $timings Total, tools and LLM time in seconds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function logPerformance(array $request, array $timings): void {
		$this->logger->info(
			message: '[ResponseGenerationHandler] Response generated - PERFORMANCE',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'provider' => $request['provider'],
				'model' => $request['config']->model,
				'responseLength' => strlen($request['response']),
				'timings' => $this->timingLabels(timings: $timings),
			]
		);
	}//end logPerformance()

	/**
	 * The timings of a run as logged: total, tool loading, LLM generation and the overhead left.
	 *
	 * @param array $timings Seconds: `total`, `tools` and `llm`.
	 *
	 * @return array<string, string> The labels.
	 */
	private function timingLabels(array $timings): array {
		return [
			'total' => (string) round($timings['total'], 2) . 's',
			'toolsLoading' => (string) round($timings['tools'], 3) . 's',
			'llmGeneration' => (string) round($timings['llm'], 2) . 's',
			'overhead' => (string) round($timings['total'] - $timings['llm'] - $timings['tools'], 3) . 's',
		];
	}//end timingLabels()

	/**
	 * Invoke the active LLPhant chat instance, preferring streaming when a
	 * channel was supplied AND the provider exposes `generateStreamOfText`.
	 *
	 * When the streaming attempt fails with `MissingFeatureException` we
	 * fall through to the blocking `generateChat()` call so the
	 * non-streaming-provider degradation clause of the SSE contract
	 * still holds. The runtime `method_exists` + try/catch combination
	 * is the authority — the provider table in design D4 is informational.
	 *
	 * @param OpenAIChat|OllamaChat $chat Configured LLPhant chat instance.
	 * @param array $messageHistory Array of LLPhantMessage objects.
	 * @param ChatStreamChannelInterface|null $channel Streaming channel, or null for blocking mode.
	 * @param string $provider Provider identifier for log context.
	 *
	 * @return string Full assistant text (concatenation of streamed chunks
	 *                when streaming was used).
	 */

	/**
	 * Wrap each FunctionInfo's tool instance with a
	 * StreamingToolInstanceWrapper when streaming is active so
	 * LLPhant's `$instance->{$func}(...$args)` dispatch goes through
	 * the wrapper's `__call` and fans `tool_call` + `tool_result`
	 * SSE frames out to the channel. When `$channel === null` the
	 * function info list passes through verbatim — load-bearing for
	 * the blocking `POST /api/chat/send` path.
	 *
	 * @param array $functionInfoObjects LLPhant FunctionInfo[] from
	 *                                   ToolManagementHandler::convertFunctionsToFunctionInfo.
	 * @param ChatStreamChannelInterface|null $channel Streaming channel, or null for blocking mode.
	 *
	 * @return array FunctionInfo[] with `$instance` rewritten when wrapping is active.
	 *
	 * @psalm-param  list<\LLPhant\Chat\FunctionInfo\FunctionInfo> $functionInfoObjects
	 * @psalm-return list<\LLPhant\Chat\FunctionInfo\FunctionInfo>
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function wrapToolsForStreaming(array $functionInfoObjects, ?ChatStreamChannelInterface $channel): array {
		if ($channel === null) {
			return $functionInfoObjects;
		}

		foreach ($functionInfoObjects as $fi) {
			if (is_object($fi->instance) === true) {
				$fi->instance = new StreamingToolInstanceWrapper(
					wrapped: $fi->instance,
					channel: $channel
				);
			}
		}

		return $functionInfoObjects;
	}//end wrapToolsForStreaming()

	/**
	 * Invoke the configured chat client, preferring streaming where possible.
	 *
	 * @param OpenAIChat|OllamaChat $chat    Configured chat client.
	 * @param array                 $request The LLPhant message history (`messageHistory`), the optional
	 *                                       streaming channel (`channel`) and the provider slug for
	 *                                       logging (`provider`).
	 *
	 * @return string The assistant's textual response.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function invokeChat(OpenAIChat|OllamaChat $chat, array $request): string {
		$channel = $request['channel'];
		// Ollama-with-tools degrades to blocking. OllamaChat::generateChatStream
		// does NOT process tool_calls — it just streams the raw assistant
		// delta. Only the blocking `generateChat` path handles the
		// tool-call branch and calls our wrapped FunctionInfo instances.
		// OpenAI's createStreamedResponse handles tool_calls during the
		// stream, so it stays on the streaming path.
		$ollamaWithTools = ($chat instanceof OllamaChat) && $this->chatHasTools(chat: $chat);

		if ($channel !== null
			&& $ollamaWithTools === false
		) {
			try {
				return $this->streamChat(chat: $chat, request: $request);
			} catch (MissingFeatureException $e) {
				// Provider advertises streaming but cannot deliver — log + degrade.
				$this->logStreamingUnavailable(provider: $request['provider'], error: $e);
			}
		}

		// Non-streaming fallback — load-bearing for POST /api/chat/send,
		// for providers whose streaming surface throws MissingFeatureException, and
		// for Ollama-with-tools where our StreamingToolInstanceWrapper
		// still fires from the blocking callFunction path so tool_call /
		// tool_result frames reach the SSE consumer even without token
		// streaming.
		return $chat->generateChat($request['messageHistory']);
	}//end invokeChat()

	/**
	 * Log that a provider could not stream and the call falls back to blocking.
	 *
	 * @param mixed                   $provider The chat provider.
	 * @param MissingFeatureException $error    Why it could not stream.
	 *
	 * @return void
	 */
	private function logStreamingUnavailable(mixed $provider, MissingFeatureException $error): void {
		$this->logger->info(
			message: '[ResponseGenerationHandler] Streaming unavailable, falling back to blocking call',
			context: ['file' => __FILE__, 'line' => __LINE__, 'provider' => $provider, 'error' => $error->getMessage()]
		);
	}//end logStreamingUnavailable()

	/**
	 * Reflect into LLPhant's chat instance to check whether any tools are
	 * registered. The `tools` property is protected on both OpenAIChat
	 * and OllamaChat; we read it via reflection to avoid forking LLPhant
	 * just to add a public getter.
	 *
	 * @param OpenAIChat|OllamaChat $chat Configured chat instance
	 *
	 * @return bool True when the instance has at least one FunctionInfo registered
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function chatHasTools(OpenAIChat|OllamaChat $chat): bool {
		try {
			$refl = new ReflectionClass($chat);
			if ($refl->hasProperty(name: 'tools') === false) {
				return false;
			}

			$prop = $refl->getProperty(name: 'tools');
			$prop->setAccessible(accessible: true);
			$tools = $prop->getValue($chat);
			return is_array($tools) && $tools !== [];
		} catch (\Throwable) {
			return false;
		}
	}//end chatHasTools()

	/**
	 * Drive the LLPhant streaming surface, forwarding each chunk to the
	 * channel's `emitToken` callback and assembling the full text for the
	 * final SSE frame.
	 *
	 * Token / tool-call separation: LLPhant's streaming generator handles
	 * tool invocation internally (see `OpenAIChat::createStreamedResponse`)
	 * — when the LLM emits `finish_reason=tool_calls` LLPhant calls the
	 * registered FunctionInfo callback itself and then resumes the stream
	 * via a follow-up `generateChat` call. The assembled tool output ends
	 * up inside the streamed text. We therefore emit each chunk as a
	 * `token` frame and the eventual `final` frame still carries the
	 * complete assistant turn. Exposing `tool_call` / `tool_result` as
	 * distinct SSE frames during streaming would require patching LLPhant
	 * to surface per-invocation hooks; tracked separately.
	 *
	 * @param OpenAIChat|OllamaChat $chat    Configured chat instance.
	 * @param array                 $request The LLPhantMessage objects (`messageHistory`) and the
	 *                                       ChatStreamChannelInterface to forward chunks to (`channel`).
	 *
	 * @return string Assembled assistant text.
	 *
	 * @throws MissingFeatureException When the provider's streaming surface throws.
	 *
	 * @spec openspec/specs/chat-ai/spec.md
	 */
	private function streamChat(OpenAIChat|OllamaChat $chat, array $request): string {
		$channel = $request['channel'];
		$stream = $chat->generateChatStream($request['messageHistory']);
		$assembled = '';

		// PSR-7 StreamInterface: read until EOF; LLPhant emits one chunk
		// per delta when `delta.content` is non-empty.
		while ($stream->eof() === false) {
			$chunk = $stream->read(1024);
			if ($chunk === '') {
				continue;
			}

			$assembled .= $chunk;
			$channel->emitToken(delta: $chunk);
		}

		return $assembled;
	}//end streamChat()
}//end class
