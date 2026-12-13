<?php

declare(strict_types=1);

// A deep host value must not crash PHP when it is freed (README.md, "No core dumps"). PHP frees a
// nested array or a chain of objects recursively in C, so each case runs in its own PHP child with
// a core limit of 1 byte. A crash is exit 139 (SIGSEGV), and the child prints no DONE.

use CodeMode\NoCoreDump;

/**
 * Run PHP code in a child with a core limit of 1 byte. The code can use $deep(kind, depth).
 *
 * @return array{int, string} exit status, stdout and stderr
 */
function hostValueChild(string $code, bool $ignoreArgs = false): array
{
    $prelude = <<<'PHP'
        final class HostValueBox implements JsonSerializable { public function __construct(public mixed $next) {} public function jsonSerialize(): mixed { return 1; } }
        final class HostValuePrivate { public function __construct(private mixed $next) {} }
        $deep = function (string $kind, int $depth): mixed {
            $v = 1;
            for ($i = 0; $i < $depth; $i++) {
                $v = match ($kind) {
                    'list' => [$v],
                    'assoc' => ['a' => $v],
                    'stdClass' => (object) ['a' => $v],
                    'box' => new HostValueBox($v),
                    'private' => new HostValuePrivate($v),
                    'mixed' => $i % 2 === 0 ? [$v] : new HostValueBox($v),
                    'arrayObject' => new ArrayObject([$v]),
                };
            }
            return $v;
        };
        PHP;
    $autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
    $process = proc_open(
        NoCoreDump::command([PHP_BINARY, '-d', 'zend.exception_ignore_args='.($ignoreArgs ? '1' : '0'), '-d', 'memory_limit=2G', '-r', 'require $argv[1]; '.$prelude.' '.$code, '--', $autoload]),
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    $out = (string) stream_get_contents($pipes[1]).(string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $out];
}

it('frees a deep value one level at a time', function (string $kind): void {
    [$status, $out] = hostValueChild('$v = $deep("'.$kind.'", 300000); CodeMode\HostValue::release($v); var_dump($v); echo "DONE";');

    expect($status)->toBe(0, $out)->and($out)->toBe("NULL\nDONE");
})->with(['list', 'assoc', 'stdClass', 'box', 'private', 'mixed', 'arrayObject']);

it('drops only its own reference when the host keeps the value', function (): void {
    [$status, $out] = hostValueChild('$v = $deep("box", 1000); $keep = $v; CodeMode\HostValue::release($v); $n = 0; for ($o = $keep; $o instanceof HostValueBox; $o = $o->next) { $n++; } echo $n, " DONE";');

    expect($status)->toBe(0, $out)->and($out)->toBe('1000 DONE');
});

it('ends on a cycle of objects and on an array that holds itself by reference', function (): void {
    $code = '$a = new stdClass; $b = new stdClass; $a->b = $b; $b->a = $a; $b->list = [$a, [$b]]; unset($b); CodeMode\HostValue::release($a);'
        .' $s = [1]; $s[] = &$s; $t = [[&$s]]; unset($s); CodeMode\HostValue::release($t); echo "DONE";';
    [$status, $out] = hostValueChild($code);

    expect($status)->toBe(0, $out)->and($out)->toBe('DONE');
});

it('sets a scalar to null', function (): void {
    [$status, $out] = hostValueChild('$v = "text"; CodeMode\HostValue::release($v); var_dump($v);');

    expect($status)->toBe(0, $out)->and($out)->toBe("NULL\n");
});

it('keeps a deep value out of the trace of the exception for a value that is not JSON data', function (string $top, bool $ignoreArgs): void {
    // Json::encode() throws for NAN or another object. With zend.exception_ignore_args=0 (the PHP
    // default) a trace would keep the deep value, and PHP would crash when the host frees the exception.
    $code = '$v = [$deep("list", 300000), '.$top.']; try { CodeMode\Json::encode($v); echo "no throw"; } catch (InvalidArgumentException $e) {'
        .' CodeMode\HostValue::release($v); echo json_encode(array_map(fn ($f) => array_key_exists("args", $f), $e->getTrace())), " ", $e->getMessage() !== "" ? "message" : "", " "; unset($e); } echo "DONE";';
    [$status, $out] = hostValueChild($code, $ignoreArgs);

    expect($status)->toBe(0, $out)->and($out)->toMatch('/^\[(false,?)*\] message DONE$/');
})->with(['NAN' => 'NAN', 'an object' => 'new DateTimeImmutable("@0")'])->with(['exception_ignore_args=0' => false, 'exception_ignore_args=1' => true]);

it('lets the reference runner survive a deep tool result', function (string $kind, string $row): void {
    // The reference runner is a host too: it drops each tool result after Json::encode().
    $code = '$tools = ["nested" => fn () => $deep("'.$kind.'", 300000)];'
        .' try { $r = (new CodeMode\Testing\ReferenceRunner)->run("await tools.nested({}); return 1;", new CodeMode\Testing\FakeBridge($tools));'
        .' echo $r->error?->type->value ?? "ok", " "; } catch (Throwable $e) { echo get_class($e), " "; } unset($r, $e, $tools); echo "DONE";';
    [$status, $out] = hostValueChild($code);

    expect($status)->toBe(0, $out)->and($out)->toBe($row.' DONE');
})->with([
    'lists' => ['list', 'limit'],
    'chain of objects' => ['box', 'InvalidArgumentException'],
]);
