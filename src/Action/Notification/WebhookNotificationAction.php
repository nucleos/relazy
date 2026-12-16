<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\Notification;

use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Output\Console;

/**
 * Posts a Slack compatible JSON payload (`{"text": "..."}`) to a webhook URL.
 * Placeholders: `{version}` and, for failure actions, `{error}`.
 */
final class WebhookNotificationAction extends BaseAction
{
    public function __construct(
        private readonly string $url,
        private readonly string $message = 'Released version {version}',
        private readonly string $failureMessage = 'Release of version {version} failed: {error}',
        private readonly float $timeout = 10.0,
    ) {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        if (!\in_array(\is_string($scheme) ? strtolower($scheme) : null, ['http', 'https'], true)) {
            throw new ConfigException('The webhook URL must use http or https');
        }
    }

    public function execute(Context $context, Console $console): void
    {
        $failure = $context->getFailure();
        $text    = strtr(null === $failure ? $this->message : $this->failureMessage, [
            '{version}' => $context->getNextVersion() ?? $context->getCurrentVersion() ?? '',
            '{error}'   => $failure?->getMessage()    ?? '',
        ]);

        if ($context->isDryRun()) {
            $console->writeWarning('Skipping notification: '.$text);

            return;
        }

        $status = $this->post(json_encode(['text' => $text], JSON_THROW_ON_ERROR));

        // A failed notification must not turn a finished release into a failed one.
        if (null === $status || $status >= 300) {
            $console->writeError(\sprintf('Notification failed (%s)', null === $status ? 'no response' : 'HTTP '.$status));

            return;
        }

        $console->writeLine('Notification sent');
    }

    private function post(string $payload): ?int
    {
        $stream = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => $payload,
            'timeout'       => $this->timeout,
            'ignore_errors' => true,
        ]]);

        // The URL often contains a secret token: suppress the warning, which would print it.
        if (false === @file_get_contents($this->url, false, $stream)) {
            return null;
        }

        $statusLine = http_get_last_response_headers()[0] ?? '';

        return 1 === preg_match('#^HTTP/\S+\s+(\d{3})#', $statusLine, $match) ? (int) $match[1] : null;
    }
}
