<?php

namespace App\Services\Ai;

use App\Services\Ai\ChatGpt\Account;
use App\Services\Ai\ChatGpt\ChatGptException;
use App\Services\Ai\ChatGpt\Responses;
use App\Services\Connections\ConnectionException;
use App\Services\Connections\ConnectionStatus;
use App\Support\Branding;

/**
 * The owner's own ChatGPT plan, through Sign in with ChatGPT. OpenAI allows it
 * for software the user runs themselves, so a hosted Docket does not offer it.
 *
 * @since 0.23.0
 */
class ChatGptAccount extends BaseProvider
{
    public function guide(): ?string
    {
        return 'chatgpt';
    }

    public function id(): string
    {
        return 'chatgpt';
    }

    public function name(): string
    {
        return 'ChatGPT account';
    }

    public function description(): string
    {
        return 'Use the ChatGPT plan you already pay for.';
    }

    public function beta(): bool
    {
        return true;
    }

    public function available(): bool
    {
        return ! config('docket.hosted');
    }

    public function billing(): string
    {
        return 'Requests use your ChatGPT plan\'s limits.';
    }

    /**
     * @since 0.23.0
     */
    public function account(): Account
    {
        $bridge = app(ChatGptBridge::class);

        return new Account($bridge, $bridge, $bridge);
    }

    /**
     * @since 0.23.0
     *
     * @return string the address to open at OpenAI
     */
    public function start(bool $switch): string
    {
        return $this->account()->start(Branding::name().' ('.rtrim((string) config('app.url'), '/').')', $switch);
    }

    /**
     * @since 0.23.0
     *
     * @throws ChatGptException
     */
    public function finish(#[\SensitiveParameter] string $address): void
    {
        $this->account()->finish($address);
        $this->refreshModels();
        app(AiSettings::class)->connected($this->id());
    }

    public function connected(): bool
    {
        return $this->account()->connected();
    }

    public function status(): ConnectionStatus
    {
        return $this->account()->lapsed() ? ConnectionStatus::NeedsAttention : parent::status();
    }

    public function problem(): ?string
    {
        return $this->account()->lapsed() ? ChatGptException::expired()->getMessage() : parent::problem();
    }

    public function check(array $values): array
    {
        throw new ConnectionException('Sign in with ChatGPT from its card.');
    }

    public function disconnect(): void
    {
        try {
            $this->account()->disconnect();
        } catch (ChatGptException $e) {
            throw new ConnectionException($e->getMessage());
        }

        $this->refreshModels();
    }

    protected function fetchModels(): iterable
    {
        try {
            return $this->responses()->models();
        } catch (ChatGptException $e) {
            throw new AiException($e->getMessage());
        }
    }

    public function ask(Question $question): Answer
    {
        $schema = $question->tags ? [
            'type' => 'object',
            'properties' => ['tags' => ['type' => 'array', 'items' => ['type' => 'string']]],
            'required' => ['tags'],
            'additionalProperties' => false,
        ] : null;

        try {
            $reply = $this->responses()->create($question->model, $question->task, $question->input, $schema);
        } catch (ChatGptException $e) {
            throw new AiException($e->getMessage());
        }

        $structured = $schema === null ? null : json_decode($reply['text'], true);

        return new Answer($reply['text'], is_array($structured) ? $structured : null, $reply['stopped']);
    }

    private function responses(): Responses
    {
        return new Responses(app(ChatGptBridge::class), $this->account());
    }
}
