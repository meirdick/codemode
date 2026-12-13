<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\Corpus;
use App\Demo\McpCall;
use App\Demo\McpClient;
use App\Demo\Tooling;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

#[Signature('codemode:matrix
    {--runners=interpreter,process,workerd,cloudflare,sandbox : Runner blocks, comma-separated}
    {--only= : An fnmatch glob on the program id, for example "opus-*" or "*-t05"}
    {--out= : Output directory (default storage/app/matrix)}
    {--real-clock : A control: the runners get the real clock (no Carbon test time); the reference stays pinned}')]
#[Description('Demo tool: run the 90 corpus programs on each runner and on the reference harness, and compare')]
class CodeModeMatrix extends Command
{
    public function handle(): int
    {
        Tooling::require();

        $runners = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('runners')))));
        $programs = Corpus::programs();
        if (filled($this->option('only'))) {
            $programs = array_filter($programs, fn (string $id): bool => fnmatch((string) $this->option('only'), $id), ARRAY_FILTER_USE_KEY);
        }
        $out = (string) ($this->option('out') ?: storage_path('app/matrix'));
        File::ensureDirectoryExists($out);

        // Rule 14.13: the host takes the clock from Carbon. With a test clock
        // it also passes seed 1. The reference gets the same inputs.
        Carbon::setTestNow(Carbon::parse(Corpus::NOW));
        $started = gmdate('Y-m-d\TH:i:s\Z');

        $this->info(count($programs).' programs, runners: reference, '.implode(', ', $runners).'. Clock: '.Corpus::NOW.' (Carbon::setTestNow).');

        $reference = [];
        foreach ($programs as $id => $file) {
            $reference[$id] = $this->send('reference', (string) file_get_contents($file));
            $this->save($out, 'reference', $id, $reference[$id]);
        }
        $this->line('reference: '.count($reference).' runs, '.collect($reference)->countBy(fn (McpCall $c) => $c->outcome())->map(fn ($n, $k) => "{$k} {$n}")->implode(', '));

        $summary = ['started' => $started, 'now' => Corpus::NOW, 'realClock' => (bool) $this->option('real-clock'), 'programs' => count($programs), 'runners' => []];

        if ($this->option('real-clock')) {
            Carbon::setTestNow();
            $this->warn('--real-clock: the runners get the real clock and a random seed.');
        }

        foreach ($runners as $runner) {
            $rows = [];
            $times = [];
            $dynamicWorkers = 0;
            foreach ($programs as $id => $file) {
                $call = $this->send($runner, (string) file_get_contents($file));
                $this->save($out, $runner, $id, $call);
                [$class, $cause] = Corpus::compare($reference[$id], $call);
                $rows[$id] = ['class' => $class, 'cause' => $cause, 'reference' => $reference[$id]->outcome(), 'runner' => $call->outcome(), 'reported' => $call->causes];
                $times[] = $call->ms;
                $dynamicWorkers += (int) ($call->executed?->result->stats['dynamicWorkers'] ?? 0);
            }
            sort($times);
            $count = fn (string $class): int => count(array_filter($rows, fn (array $r): bool => $r['class'] === $class));
            $summary['runners'][$runner] = [
                'same' => $count('same'),
                'unsupported' => $count('unsupported'),
                'different' => $count('different'),
                'medianMs' => round($times[intdiv(count($times), 2)] ?? 0, 1),
                'dynamicWorkers' => $dynamicWorkers,
                'notSame' => array_filter($rows, fn (array $r): bool => $r['class'] !== 'same'),
            ];
            $this->line(sprintf('%-12s same %d, unsupported %d, different %d of %d', $runner, $count('same'), $count('unsupported'), $count('different'), count($programs)));
            foreach ($summary['runners'][$runner]['notSame'] as $id => $row) {
                $this->line("    {$id}: {$row['class']}: {$row['cause']}".($row['reported'] === [] ? '' : ' | reported: '.implode(' / ', $row['reported'])));
            }
        }

        $summary['finished'] = gmdate('Y-m-d\TH:i:s\Z');
        file_put_contents("{$out}/summary.json", json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        $this->info("Wrote {$out}/summary.json");

        $different = array_sum(array_map(fn (array $r): int => $r['different'], $summary['runners']));

        return $different === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function send(string $runner, string $source): McpCall
    {
        return (new McpClient('/mcp/corpus', config: ['codemode.default' => $runner]))->executeCode($source);
    }

    private function save(string $out, string $runner, string $id, McpCall $call): void
    {
        File::ensureDirectoryExists("{$out}/{$runner}");
        file_put_contents("{$out}/{$runner}/{$id}.json", json_encode([
            'outcome' => $call->outcome(),
            'answer' => $call->text() ?? $call->protocolSummary(),
            'ms' => round($call->ms, 2),
            'toolNames' => $call->executed?->toolNames,
            'stats' => $call->executed?->result->stats,
            'fault' => $call->failed?->reason->value,
            'reported' => $call->causes,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }
}
