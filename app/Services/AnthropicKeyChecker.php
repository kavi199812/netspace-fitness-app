<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Contracts\KeyChecker;

class AnthropicKeyChecker implements KeyChecker
{
    public function check(string $key, string $model): void
    {
        $client = new Client(apiKey: $key, requestOptions: ['timeout' => 20.0, 'maxRetries' => 0]);

        try {
            // About 20 tokens in, a few out: costs a tiny fraction of a cent.
            $client->messages->create(
                model: $model,
                maxTokens: 16,
                messages: [['role' => 'user', 'content' => 'Reply with OK.']],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new KeyCheckFailed('Anthropic rejected this key. Check that it is copied correctly and not revoked.');
        } catch (RateLimitException) {
            throw new KeyCheckFailed('The key is valid, but Anthropic is rate limiting it right now. Try again in a minute.');
        } catch (APIConnectionException) {
            // Includes timeouts. Not a key problem: the server could not reach Anthropic at all.
            throw new KeyCheckFailed('Your server could not reach Anthropic (network or SSL problem). If this is your local PC, restart "php artisan serve" and try again.');
        } catch (APIException $e) {
            // Typical cause: no billing / credit balance on the Anthropic account.
            throw new KeyCheckFailed('Anthropic returned an error. Check that billing or credits are set up on your Anthropic account. ('.mb_substr(strip_tags($e->getMessage()), 0, 160).')');
        }
    }
}
