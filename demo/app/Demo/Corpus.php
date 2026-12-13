<?php

declare(strict_types=1);

namespace App\Demo;

use RuntimeException;

/**
 * Demo tooling. The 90 shop programs of the corpus (a copy is in
 * packages/laravel-mcp/tests/Fixtures/shop): the 10 gold programs and 80
 * model-written programs (4 models x 2 variants x 10 tasks).
 */
final class Corpus
{
    /** The clock of the corpus tool sets (meta.today), pinned with Carbon. */
    public const NOW = '2026-12-01T00:00:00Z';

    /** The outcomes of a program (rule 7.1). Any other answer row is a fault of the runner or the host. */
    public const PROGRAM_OUTCOMES = ['ok', 'syntax', 'unsupported', 'runtime', 'tool', 'limit'];

    public static function root(): string
    {
        $root = (string) config('demo.corpus');

        if (! is_dir($root.'/programs/shop')) {
            throw new RuntimeException("No corpus at {$root}. Set DEMO_CORPUS.");
        }

        return $root;
    }

    /**
     * @return array<string, string> id => program file, for example "gold-t01", "opus-a-t05"
     */
    public static function programs(): array
    {
        $root = self::root();
        $programs = [];

        foreach (glob("{$root}/toolsets/shop/gold/t*.js") ?: [] as $file) {
            $programs['gold-'.basename($file, '.js')] = $file;
        }

        foreach (glob("{$root}/programs/shop/*/*/t*.js") ?: [] as $file) {
            $programs[str_replace('/', '-', substr($file, strlen("{$root}/programs/shop/"), -3))] = $file;
        }

        return $programs;
    }

    /**
     * Compare the answer of a runner with the answer of the reference, both
     * through the same route, tools, host and pinned clock (rule 1.4):
     *
     * - same: both ok with the same answer text (result JSON as the runner
     *   gave it, logs, toolCalls, note), or both failed with the same error
     *   type, the same logs and the same toolCalls. Error messages are not
     *   compared (rule 1.5).
     * - unsupported: the runner refused the program with `unsupported`.
     * - different: any other pair. A pair where either side is not a program
     *   outcome (a runner fault, a host fault, a stop, no answer) is always
     *   different, also when both sides have the same fault.
     *
     * Both "same" classes also need the same journal: the program names of
     * the calls that reached the bridge, in order (ProgramExecuted::$toolNames,
     * rule 4.6). Only an in-process call carries it; over HTTP it is null on
     * both sides and not compared.
     *
     * @return array{0: 'same'|'unsupported'|'different', 1: string}
     */
    public static function compare(McpCall $reference, McpCall $runner): array
    {
        $a = $reference->envelope();
        $b = $runner->envelope();

        if ($a === null || $b === null) {
            return ['different', 'no answer: '.($a === null ? 'reference ' : 'runner ').($a === null ? $reference : $runner)->protocolSummary()];
        }

        foreach (['reference' => $reference, 'runner' => $runner] as $side => $call) {
            if (! in_array($call->outcome(), self::PROGRAM_OUTCOMES, true)) {
                $error = $call->envelope()?->error;

                return ['different', "{$side} gave no program outcome: {$call->outcome()}".(isset($error->reason) ? " ({$error->reason})" : '').': '.mb_strimwidth((string) ($error->message ?? ''), 0, 200, '...')];
            }
        }

        $journal = fn (McpCall $call): ?array => $call->executed?->toolNames;
        if ($journal($reference) !== $journal($runner)) {
            return ['different', 'the journals differ: reference ['.implode(', ', $journal($reference) ?? ['none']).'], runner ['.implode(', ', $journal($runner) ?? ['none']).']'];
        }

        if ($reference->outcome() === 'ok' && $runner->outcome() === 'ok') {
            if ($reference->text() === $runner->text()) {
                return ['same', ''];
            }

            $parts = [];
            foreach (['result', 'logs', 'toolCalls', 'note'] as $key) {
                if (json_encode($a->{$key} ?? null) !== json_encode($b->{$key} ?? null)) {
                    $parts[] = $key;
                }
            }

            return ['different', 'ok on both; differs in '.($parts === [] ? 'the JSON text' : implode(', ', $parts))];
        }

        if ($runner->outcome() === 'unsupported' && $reference->outcome() !== 'unsupported') {
            return ['unsupported', (string) ($b->error->message ?? '')];
        }

        if ($reference->outcome() === $runner->outcome()) {
            $same = json_encode($a->logs ?? null) === json_encode($b->logs ?? null) && ($a->toolCalls ?? null) === ($b->toolCalls ?? null);

            return $same ? ['same', ''] : ['different', "{$runner->outcome()} on both; logs or toolCalls differ"];
        }

        $message = $b->error->message ?? $b->error->reason ?? '';

        return ['different', "reference {$reference->outcome()}, runner {$runner->outcome()}: ".mb_strimwidth((string) $message, 0, 200, '...')];
    }
}
