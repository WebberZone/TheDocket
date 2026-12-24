<?php

namespace App\Services\Ai\ChatGpt;

use RuntimeException;

/**
 * Something about the ChatGPT connection failed. The message is plain words
 * for the owner and never quotes a reply.
 *
 * @since 0.23.0
 */
class ChatGptException extends RuntimeException
{
    public static function expired(): self
    {
        return new self('Your ChatGPT sign-in expired. Sign in again.');
    }

    public static function refused(): self
    {
        return new self('OpenAI refused access. Your ChatGPT plan or workspace may not allow this.');
    }

    public static function limit(): self
    {
        return new self('You have reached your ChatGPT plan\'s limit. See Usage in ChatGPT\'s settings.');
    }

    public static function address(): self
    {
        return new self('That is not the address from this sign-in. Copy the whole address, starting with http://127.0.0.1:1455, or start again.');
    }

    public static function unavailable(): self
    {
        return new self('OpenAI could not be reached. Try again later.');
    }

    public static function unverified(): self
    {
        return new self('The sign-in could not be verified. Start again.');
    }
}
