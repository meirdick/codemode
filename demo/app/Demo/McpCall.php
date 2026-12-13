<?php

declare(strict_types=1);

namespace App\Demo;

use CodeMode\Laravel\Events\ProgramExecuted;
use CodeMode\Laravel\Events\RunnerFailed;

/**
 * Demo tooling. One MCP request and its answer, as the client got it.
 */
final class McpCall
{
    /**
     * In process only: the events of the run and the exceptions that the app
     * reported (what storage/logs/laravel.log gets). The client never gets these.
     *
     * @var list<string>
     */
    public array $causes = [];

    public ?ProgramExecuted $executed = null;

    public ?RunnerFailed $failed = null;

    /**
     * @param  array<string, mixed>|null  $message  the JSON-RPC answer to the request
     * @param  list<array<string, mixed>>  $notifications  messages before the answer (a stream)
     */
    public function __construct(
        public readonly int $status,
        public readonly string $contentType,
        public readonly string $body,
        public readonly float $ms,
        public readonly ?array $message,
        public readonly array $notifications = [],
    ) {}

    public static function parse(int $id, int $status, string $contentType, string $body, float $ms): self
    {
        $messages = [];

        if (str_contains($contentType, 'text/event-stream')) {
            foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
                if (str_starts_with($line, 'data:') && is_array($decoded = json_decode(trim(substr($line, 5)), true))) {
                    $messages[] = $decoded;
                }
            }
        } elseif (is_array($decoded = json_decode($body, true))) {
            $messages = array_is_list($decoded) ? $decoded : [$decoded];
        }

        $answer = null;
        $notifications = [];
        foreach ($messages as $message) {
            if (($message['id'] ?? null) === $id) {
                $answer = $message;
            } else {
                $notifications[] = $message;
            }
        }

        return new self($status, $contentType, $body, $ms, $answer, $notifications);
    }

    public function isError(): bool
    {
        return (bool) ($this->message['result']['isError'] ?? false) || isset($this->message['error']);
    }

    /** The text of the last content block of the tool result: for execute_code, the answer JSON. */
    public function text(): ?string
    {
        $content = $this->message['result']['content'] ?? null;

        if (! is_array($content) || $content === []) {
            return null;
        }

        $last = $content[array_key_last($content)];

        return is_string($last['text'] ?? null) ? $last['text'] : null;
    }

    /** The answer JSON, with JSON objects as stdClass so that {} and [] stay different. */
    public function envelope(): ?object
    {
        $text = $this->text();
        $decoded = $text === null ? null : json_decode($text, false);

        return is_object($decoded) ? $decoded : null;
    }

    /** "ok", the error type of the answer, or "protocol" when the answer is not an execute_code answer. */
    public function outcome(): string
    {
        $envelope = $this->envelope();

        if ($envelope === null) {
            return 'protocol';
        }

        return ($envelope->ok ?? false) === true ? 'ok' : (string) ($envelope->error->type ?? 'unknown');
    }

    /** A short text for the protocol case: the HTTP status and the start of the body. */
    public function protocolSummary(): string
    {
        $error = $this->message['error']['message'] ?? null;

        return "HTTP {$this->status}".($error !== null ? ", JSON-RPC error: {$error}" : ', body: '.substr(trim($this->body), 0, 300));
    }
}
