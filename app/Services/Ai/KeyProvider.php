<?php

namespace App\Services\Ai;

use App\Exceptions\FetchFailedException;
use App\Services\Connections\ConnectionException;
use App\Services\Connections\Field;
use App\Services\Fetching\SafeHttpClient;
use Illuminate\Http\Client\ConnectionException as HttpConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\AiManager;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * A provider used with the owner's own API key, at its fixed official
 * address, through laravel/ai.
 *
 * @since 0.23.0
 */
abstract class KeyProvider extends BaseProvider
{
    /**
     * Fixed, and passed to the package explicitly, so no environment variable
     * can redirect an article or a key.
     */
    abstract protected function url(): string;

    public function fields(): array
    {
        // Anthropic keeps the name its key had when it was the only provider.
        return [Field::secret('key', 'API key', key: $this->id() === 'anthropic' ? 'ai.api_key' : 'ai.api_key.'.$this->id())];
    }

    public function check(array $values): array
    {
        try {
            $this->get($this->checkUrl(), (string) $values['key']);
        } catch (AiException $e) {
            throw new ConnectionException($e->getMessage());
        }

        return $values;
    }

    /**
     * A request that only a good key passes.
     */
    protected function checkUrl(): string
    {
        return $this->url().'/models';
    }

    /**
     * @return array<string, string>
     */
    protected function headers(#[\SensitiveParameter] string $key): array
    {
        return ['Authorization' => 'Bearer '.$key];
    }

    protected function fetchModels(): iterable
    {
        foreach ((array) ($this->get($this->url().'/models', (string) $this->value('key'))['data'] ?? []) as $model) {
            yield [$model['id'] ?? null, $model['id'] ?? null];
        }
    }

    /**
     * @return array<mixed>
     *
     * @throws AiException
     */
    protected function get(string $url, #[\SensitiveParameter] string $key): array
    {
        try {
            $response = app(SafeHttpClient::class)->api('GET', $url, $this->headers($key), timeout: 20);
        } catch (FetchFailedException) {
            throw new AiException($this->name().' could not be reached. Try again later.');
        }

        if ($response->status < 200 || $response->status >= 300) {
            throw new AiException(match ($response->status) {
                400, 401, 403 => $this->name().' rejected the API key.',
                429 => $this->name().' is busy. Try again later.',
                default => "{$this->name()} returned HTTP {$response->status}.",
            });
        }

        $data = json_decode($response->body, true);

        return is_array($data) ? $data : throw new AiException($this->name().' gave an answer that could not be understood.');
    }

    /**
     * The package's provider is built from the stored key for this one call
     * and forgotten afterwards. Redirects are not followed, so the key and the
     * article only ever go to the fixed address.
     *
     * @since 0.23.0
     */
    public function ask(Question $question): Answer
    {
        $agent = $question->tags ? new TagAgent($question->task, $question->model) : new ArticleAgent($question->task, $question->model);

        // Resolved here only, so a fault in the package cannot stop an article being read.
        $ai = app(AiManager::class);

        try {
            $built = $ai->build([
                'driver' => $this->id(),
                'key' => $this->value('key'),
                'url' => $this->url(),
                // OpenAI is asked not to store the request; other drivers do not read this.
                'store' => false,
            ]);

            $response = Http::withoutGlobalConfiguration(function () use ($agent, $built, $question): AgentResponse {
                Http::globalOptions(['allow_redirects' => false]);

                return $agent->prompt($question->input, provider: $built->name(), model: $question->model, timeout: (int) config('docket.ai.timeout'));
            });
        } catch (Throwable $e) {
            throw $this->explain($e);
        } finally {
            $ai->flushState();
        }

        return new Answer(
            $response->text,
            $response instanceof StructuredAgentResponse ? $response->structured : null,
            match ($response->steps->last()?->finishReason) {
                FinishReason::ContentFilter => Answer::DECLINED,
                FinishReason::Length => Answer::INCOMPLETE,
                default => null,
            },
        );
    }

    // The original exception is not chained: its message can quote the request.
    private function explain(Throwable $e): AiException
    {
        $status = $e instanceof RequestException ? $e->response->status() : (int) $e->getCode();
        Log::warning('An AI request failed.', ['status' => $status, 'exception' => $e::class]);

        return new AiException(match (true) {
            $e instanceof InvalidApiKeyException, $status === 401, $status === 403 => 'The AI service rejected the API key.',
            $e instanceof InsufficientCreditsException, $status === 402 => 'Your account with the AI service is out of credit.',
            $e instanceof RateLimitedException, $e instanceof ProviderOverloadedException, $status === 429, $status >= 500 => 'The AI service is busy. Try again later.',
            $e instanceof ProviderConnectionException, $e instanceof HttpConnectionException => 'The AI service could not be reached. Try again later.',
            $status >= 400 => "The AI service could not do that (HTTP {$status}). Check the model name.",
            default => 'The AI service did not give a usable answer.',
        });
    }
}
