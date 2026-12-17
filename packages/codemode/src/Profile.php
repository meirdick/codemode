<?php

declare(strict_types=1);

namespace CodeMode;

/**
 * Lists of JavaScript profile version 1 that every runner shares
 * (SPEC.md section 13). reference/profile.json holds the same values for
 * the reference harness; a test checks that the two agree.
 */
final class Profile
{
    public const VERSION = 1;

    /**
     * Rule 13.4: the own global names of a node 26 vm.createContext({})
     * context, minus ABSENT_GLOBALS, plus structuredClone, tools and console
     * (console is in the node list). In node's order.
     *
     * @var list<string>
     */
    public const GLOBALS = [
        'Object', 'Function', 'Array', 'Number', 'parseFloat', 'parseInt', 'Infinity', 'NaN', 'undefined',
        'Boolean', 'String', 'Symbol', 'Date', 'Promise', 'RegExp', 'Error', 'AggregateError', 'EvalError',
        'RangeError', 'ReferenceError', 'SyntaxError', 'TypeError', 'URIError', 'globalThis', 'JSON', 'Math',
        'Intl', 'ArrayBuffer', 'Uint8Array', 'Int8Array', 'Uint16Array', 'Int16Array', 'Uint32Array',
        'Int32Array', 'BigUint64Array', 'BigInt64Array', 'Uint8ClampedArray', 'Float32Array', 'Float64Array',
        'Float16Array', 'DataView', 'Map', 'BigInt', 'Set', 'Iterator', 'WeakMap', 'WeakSet', 'Proxy', 'Reflect',
        'FinalizationRegistry', 'WeakRef', 'decodeURI', 'decodeURIComponent', 'encodeURI', 'encodeURIComponent',
        'escape', 'unescape', 'isFinite', 'isNaN', 'console', 'SuppressedError', 'DisposableStack',
        'AsyncDisposableStack', 'structuredClone', 'tools', 'input',
    ];

    /**
     * Rule 13.5: names that give I/O, time, randomness or code. Each runner
     * defines an accessor on globalThis for each; any access ends the run
     * with unsupported.
     *
     * @var list<string>
     */
    public const ABSENT_GLOBALS = [
        'fetch', 'setTimeout', 'setInterval', 'setImmediate', 'clearTimeout', 'clearInterval', 'queueMicrotask',
        'process', 'require', 'module', 'Buffer', 'crypto', 'performance', 'Temporal', 'navigator', 'scheduler',
        'URL', 'URLSearchParams', 'TextEncoder', 'TextDecoder', 'atob', 'btoa', 'AbortController', 'AbortSignal',
        'Request', 'Response', 'Headers', 'WebSocket', 'WebAssembly', 'SharedArrayBuffer', 'Atomics', 'eval',
        'Deno', 'Bun',
    ];

    /**
     * Rule 13.5: advice after "<name> is not available in this runtime."
     *
     * @var array<string, string>
     */
    public const ABSENT_ADVICE = [
        'crypto' => 'Use Math.random().',
    ];

    /**
     * Rule 13.4: the own property names (string keys, sorted) of each
     * built-in of GLOBALS that is a function or an object, of its prototype,
     * and of each Intl constructor and its prototype, as the reference realm
     * on node 26 has them. Date.prototype.toTemporalInstant is an accessor
     * that ends the run with unsupported (Temporal is absent). Made by
     * reference/run-node.mjs MEMBERS; a test checks it against the reference.
     *
     * @var array<string, list<string>>
     */
    public const BUILTIN_MEMBERS = [
        'AggregateError' => ['length', 'name', 'prototype'],
        'AggregateError.prototype' => ['constructor', 'message', 'name'],
        'Array' => ['from', 'fromAsync', 'isArray', 'length', 'name', 'of', 'prototype'],
        'Array.prototype' => ['at', 'concat', 'constructor', 'copyWithin', 'entries', 'every', 'fill', 'filter', 'find', 'findIndex', 'findLast', 'findLastIndex', 'flat', 'flatMap', 'forEach', 'includes', 'indexOf', 'join', 'keys', 'lastIndexOf', 'length', 'map', 'pop', 'push', 'reduce', 'reduceRight', 'reverse', 'shift', 'slice', 'some', 'sort', 'splice', 'toLocaleString', 'toReversed', 'toSorted', 'toSpliced', 'toString', 'unshift', 'values', 'with'],
        'ArrayBuffer' => ['isView', 'length', 'name', 'prototype'],
        'ArrayBuffer.prototype' => ['byteLength', 'constructor', 'detached', 'maxByteLength', 'resizable', 'resize', 'slice', 'transfer', 'transferToFixedLength'],
        'AsyncDisposableStack' => ['length', 'name', 'prototype'],
        'AsyncDisposableStack.prototype' => ['adopt', 'constructor', 'defer', 'disposeAsync', 'disposed', 'move', 'use'],
        'BigInt' => ['asIntN', 'asUintN', 'length', 'name', 'prototype'],
        'BigInt.prototype' => ['constructor', 'toLocaleString', 'toString', 'valueOf'],
        'BigInt64Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'BigInt64Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'BigUint64Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'BigUint64Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Boolean' => ['length', 'name', 'prototype'],
        'Boolean.prototype' => ['constructor', 'toString', 'valueOf'],
        'DataView' => ['length', 'name', 'prototype'],
        'DataView.prototype' => ['buffer', 'byteLength', 'byteOffset', 'constructor', 'getBigInt64', 'getBigUint64', 'getFloat16', 'getFloat32', 'getFloat64', 'getInt16', 'getInt32', 'getInt8', 'getUint16', 'getUint32', 'getUint8', 'setBigInt64', 'setBigUint64', 'setFloat16', 'setFloat32', 'setFloat64', 'setInt16', 'setInt32', 'setInt8', 'setUint16', 'setUint32', 'setUint8'],
        'Date' => ['UTC', 'length', 'name', 'now', 'parse', 'prototype'],
        'Date.prototype' => ['constructor', 'getDate', 'getDay', 'getFullYear', 'getHours', 'getMilliseconds', 'getMinutes', 'getMonth', 'getSeconds', 'getTime', 'getTimezoneOffset', 'getUTCDate', 'getUTCDay', 'getUTCFullYear', 'getUTCHours', 'getUTCMilliseconds', 'getUTCMinutes', 'getUTCMonth', 'getUTCSeconds', 'getYear', 'setDate', 'setFullYear', 'setHours', 'setMilliseconds', 'setMinutes', 'setMonth', 'setSeconds', 'setTime', 'setUTCDate', 'setUTCFullYear', 'setUTCHours', 'setUTCMilliseconds', 'setUTCMinutes', 'setUTCMonth', 'setUTCSeconds', 'setYear', 'toDateString', 'toGMTString', 'toISOString', 'toJSON', 'toLocaleDateString', 'toLocaleString', 'toLocaleTimeString', 'toString', 'toTemporalInstant', 'toTimeString', 'toUTCString', 'valueOf'],
        'DisposableStack' => ['length', 'name', 'prototype'],
        'DisposableStack.prototype' => ['adopt', 'constructor', 'defer', 'dispose', 'disposed', 'move', 'use'],
        'Error' => ['captureStackTrace', 'isError', 'length', 'name', 'prototype', 'stackTraceLimit'],
        'Error.prototype' => ['constructor', 'message', 'name', 'toString'],
        'EvalError' => ['length', 'name', 'prototype'],
        'EvalError.prototype' => ['constructor', 'message', 'name'],
        'FinalizationRegistry' => ['length', 'name', 'prototype'],
        'FinalizationRegistry.prototype' => ['constructor', 'register', 'unregister'],
        'Float16Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Float16Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Float32Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Float32Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Float64Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Float64Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Function' => ['length', 'name', 'prototype'],
        'Function.prototype' => ['apply', 'arguments', 'bind', 'call', 'caller', 'constructor', 'length', 'name', 'toString'],
        'Int16Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Int16Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Int32Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Int32Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Int8Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Int8Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Intl' => ['Collator', 'DateTimeFormat', 'DisplayNames', 'DurationFormat', 'ListFormat', 'Locale', 'NumberFormat', 'PluralRules', 'RelativeTimeFormat', 'Segmenter', 'getCanonicalLocales', 'supportedValuesOf'],
        'Iterator' => ['concat', 'from', 'length', 'name', 'prototype'],
        'Iterator.prototype' => ['constructor', 'drop', 'every', 'filter', 'find', 'flatMap', 'forEach', 'map', 'reduce', 'some', 'take', 'toArray'],
        'JSON' => ['isRawJSON', 'parse', 'rawJSON', 'stringify'],
        'Map' => ['groupBy', 'length', 'name', 'prototype'],
        'Map.prototype' => ['clear', 'constructor', 'delete', 'entries', 'forEach', 'get', 'getOrInsert', 'getOrInsertComputed', 'has', 'keys', 'set', 'size', 'values'],
        'Math' => ['E', 'LN10', 'LN2', 'LOG10E', 'LOG2E', 'PI', 'SQRT1_2', 'SQRT2', 'abs', 'acos', 'acosh', 'asin', 'asinh', 'atan', 'atan2', 'atanh', 'cbrt', 'ceil', 'clz32', 'cos', 'cosh', 'exp', 'expm1', 'f16round', 'floor', 'fround', 'hypot', 'imul', 'log', 'log10', 'log1p', 'log2', 'max', 'min', 'pow', 'random', 'round', 'sign', 'sin', 'sinh', 'sqrt', 'tan', 'tanh', 'trunc'],
        'Number' => ['EPSILON', 'MAX_SAFE_INTEGER', 'MAX_VALUE', 'MIN_SAFE_INTEGER', 'MIN_VALUE', 'NEGATIVE_INFINITY', 'NaN', 'POSITIVE_INFINITY', 'isFinite', 'isInteger', 'isNaN', 'isSafeInteger', 'length', 'name', 'parseFloat', 'parseInt', 'prototype'],
        'Number.prototype' => ['constructor', 'toExponential', 'toFixed', 'toLocaleString', 'toPrecision', 'toString', 'valueOf'],
        'Object' => ['assign', 'create', 'defineProperties', 'defineProperty', 'entries', 'freeze', 'fromEntries', 'getOwnPropertyDescriptor', 'getOwnPropertyDescriptors', 'getOwnPropertyNames', 'getOwnPropertySymbols', 'getPrototypeOf', 'groupBy', 'hasOwn', 'is', 'isExtensible', 'isFrozen', 'isSealed', 'keys', 'length', 'name', 'preventExtensions', 'prototype', 'seal', 'setPrototypeOf', 'values'],
        'Object.prototype' => ['__defineGetter__', '__defineSetter__', '__lookupGetter__', '__lookupSetter__', '__proto__', 'constructor', 'hasOwnProperty', 'isPrototypeOf', 'propertyIsEnumerable', 'toLocaleString', 'toString', 'valueOf'],
        'Promise' => ['all', 'allSettled', 'any', 'length', 'name', 'prototype', 'race', 'reject', 'resolve', 'try', 'withResolvers'],
        'Promise.prototype' => ['catch', 'constructor', 'finally', 'then'],
        'Proxy' => ['length', 'name', 'revocable'],
        'RangeError' => ['length', 'name', 'prototype'],
        'RangeError.prototype' => ['constructor', 'message', 'name'],
        'ReferenceError' => ['length', 'name', 'prototype'],
        'ReferenceError.prototype' => ['constructor', 'message', 'name'],
        'Reflect' => ['apply', 'construct', 'defineProperty', 'deleteProperty', 'get', 'getOwnPropertyDescriptor', 'getPrototypeOf', 'has', 'isExtensible', 'ownKeys', 'preventExtensions', 'set', 'setPrototypeOf'],
        'RegExp' => ['$&', '$\'', '$+', '$1', '$2', '$3', '$4', '$5', '$6', '$7', '$8', '$9', '$_', '$`', 'escape', 'input', 'lastMatch', 'lastParen', 'leftContext', 'length', 'name', 'prototype', 'rightContext'],
        'RegExp.prototype' => ['compile', 'constructor', 'dotAll', 'exec', 'flags', 'global', 'hasIndices', 'ignoreCase', 'multiline', 'source', 'sticky', 'test', 'toString', 'unicode', 'unicodeSets'],
        'Set' => ['length', 'name', 'prototype'],
        'Set.prototype' => ['add', 'clear', 'constructor', 'delete', 'difference', 'entries', 'forEach', 'has', 'intersection', 'isDisjointFrom', 'isSubsetOf', 'isSupersetOf', 'keys', 'size', 'symmetricDifference', 'union', 'values'],
        'String' => ['fromCharCode', 'fromCodePoint', 'length', 'name', 'prototype', 'raw'],
        'String.prototype' => ['anchor', 'at', 'big', 'blink', 'bold', 'charAt', 'charCodeAt', 'codePointAt', 'concat', 'constructor', 'endsWith', 'fixed', 'fontcolor', 'fontsize', 'includes', 'indexOf', 'isWellFormed', 'italics', 'lastIndexOf', 'length', 'link', 'localeCompare', 'match', 'matchAll', 'normalize', 'padEnd', 'padStart', 'repeat', 'replace', 'replaceAll', 'search', 'slice', 'small', 'split', 'startsWith', 'strike', 'sub', 'substr', 'substring', 'sup', 'toLocaleLowerCase', 'toLocaleUpperCase', 'toLowerCase', 'toString', 'toUpperCase', 'toWellFormed', 'trim', 'trimEnd', 'trimLeft', 'trimRight', 'trimStart', 'valueOf'],
        'SuppressedError' => ['length', 'name', 'prototype'],
        'SuppressedError.prototype' => ['constructor', 'message', 'name'],
        'Symbol' => ['asyncDispose', 'asyncIterator', 'dispose', 'for', 'hasInstance', 'isConcatSpreadable', 'iterator', 'keyFor', 'length', 'match', 'matchAll', 'name', 'prototype', 'replace', 'search', 'species', 'split', 'toPrimitive', 'toStringTag', 'unscopables'],
        'Symbol.prototype' => ['constructor', 'description', 'toString', 'valueOf'],
        'SyntaxError' => ['length', 'name', 'prototype'],
        'SyntaxError.prototype' => ['constructor', 'message', 'name'],
        'TypeError' => ['length', 'name', 'prototype'],
        'TypeError.prototype' => ['constructor', 'message', 'name'],
        'URIError' => ['length', 'name', 'prototype'],
        'URIError.prototype' => ['constructor', 'message', 'name'],
        'Uint16Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Uint16Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Uint32Array' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Uint32Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'Uint8Array' => ['BYTES_PER_ELEMENT', 'fromBase64', 'fromHex', 'length', 'name', 'prototype'],
        'Uint8Array.prototype' => ['BYTES_PER_ELEMENT', 'constructor', 'setFromBase64', 'setFromHex', 'toBase64', 'toHex'],
        'Uint8ClampedArray' => ['BYTES_PER_ELEMENT', 'length', 'name', 'prototype'],
        'Uint8ClampedArray.prototype' => ['BYTES_PER_ELEMENT', 'constructor'],
        'WeakMap' => ['length', 'name', 'prototype'],
        'WeakMap.prototype' => ['constructor', 'delete', 'get', 'getOrInsert', 'getOrInsertComputed', 'has', 'set'],
        'WeakRef' => ['length', 'name', 'prototype'],
        'WeakRef.prototype' => ['constructor', 'deref'],
        'WeakSet' => ['length', 'name', 'prototype'],
        'WeakSet.prototype' => ['add', 'constructor', 'delete', 'has'],
        'console' => ['debug', 'error', 'info', 'log', 'warn'],
        'decodeURI' => ['length', 'name'],
        'decodeURIComponent' => ['length', 'name'],
        'encodeURI' => ['length', 'name'],
        'encodeURIComponent' => ['length', 'name'],
        'escape' => ['length', 'name'],
        'isFinite' => ['length', 'name'],
        'isNaN' => ['length', 'name'],
        'parseFloat' => ['length', 'name'],
        'parseInt' => ['length', 'name'],
        'structuredClone' => ['length', 'name'],
        'unescape' => ['length', 'name'],
        'Intl.Collator' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.Collator.prototype' => ['compare', 'constructor', 'resolvedOptions'],
        'Intl.DateTimeFormat' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.DateTimeFormat.prototype' => ['constructor', 'format', 'formatRange', 'formatRangeToParts', 'formatToParts', 'resolvedOptions'],
        'Intl.DisplayNames' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.DisplayNames.prototype' => ['constructor', 'of', 'resolvedOptions'],
        'Intl.DurationFormat' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.DurationFormat.prototype' => ['constructor', 'format', 'formatToParts', 'resolvedOptions'],
        'Intl.ListFormat' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.ListFormat.prototype' => ['constructor', 'format', 'formatToParts', 'resolvedOptions'],
        'Intl.Locale' => ['length', 'name', 'prototype'],
        'Intl.Locale.prototype' => ['baseName', 'calendar', 'caseFirst', 'collation', 'constructor', 'firstDayOfWeek', 'getCalendars', 'getCollations', 'getHourCycles', 'getNumberingSystems', 'getTextInfo', 'getTimeZones', 'getWeekInfo', 'hourCycle', 'language', 'maximize', 'minimize', 'numberingSystem', 'numeric', 'region', 'script', 'toString'],
        'Intl.NumberFormat' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.NumberFormat.prototype' => ['constructor', 'format', 'formatRange', 'formatRangeToParts', 'formatToParts', 'resolvedOptions'],
        'Intl.PluralRules' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.PluralRules.prototype' => ['constructor', 'resolvedOptions', 'select', 'selectRange'],
        'Intl.RelativeTimeFormat' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.RelativeTimeFormat.prototype' => ['constructor', 'format', 'formatToParts', 'resolvedOptions'],
        'Intl.Segmenter' => ['length', 'name', 'prototype', 'supportedLocalesOf'],
        'Intl.Segmenter.prototype' => ['constructor', 'resolvedOptions', 'segment'],
        'Intl.getCanonicalLocales' => ['length', 'name'],
        'Intl.supportedValuesOf' => ['length', 'name'],
    ];

    /**
     * Rule 13.9: the locales of the profile, in any case.
     *
     * @var list<string>
     */
    public const LOCALES = ['en-US', 'en-GB', 'en-CA', 'en'];

    /**
     * Rule 13.7: the accepted date texts of Date.parse() and new Date(string).
     * The patterns work in PCRE and in JavaScript. A text that no pattern
     * matches ends the run with unsupported. A text of 'noDigit' gives NaN.
     *
     * @var array<string, string>
     */
    public const DATE_PATTERNS = [
        // ECMAScript date-time string format (no year -000000), 1 to 9 fraction digits, offset Z, ±HH:mm or ±HHmm, T or a space.
        'iso' => '^(?:\+\d{6}|-(?!000000)\d{6}|\d{4})(?:-\d{2}(?:-\d{2})?)?(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,9})?)?(?:Z|[+-]\d{2}:?\d{2})?)?$',
        // RFC 2822 as toUTCString, PHP DATE_RFC2822 and DATE_RFC7231 write it, with a day of one or two digits (RFC 5322).
        'rfc2822' => '^(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun), \d{1,2} (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{4} \d{2}:\d{2}:\d{2} (?:GMT|[+-]\d{4})$',
        // The output of Date.prototype.toString().
        'toString' => '^(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun) (?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{2} -?\d{4,6} \d{2}:\d{2}:\d{2} GMT[+-]\d{4}(?: \([^()]+\))?$',
        // A text with no ASCII digit. It is not a date: the value is NaN (Invalid Date) on every
        // runner, without a parse (V8 gives NaN for every such text).
        'noDigit' => '^[^0-9]*$',
    ];

    /**
     * Rule 4.9 and 14.20: names that are not program names. The ECMAScript
     * reserved words, the strict-mode reserved words, and await, yield,
     * let and static. __proto__ is refused apart.
     *
     * @var list<string>
     */
    public const RESERVED_WORDS = [
        'await', 'break', 'case', 'catch', 'class', 'const', 'continue', 'debugger', 'default', 'delete', 'do',
        'else', 'enum', 'export', 'extends', 'false', 'finally', 'for', 'function', 'if', 'implements', 'import',
        'in', 'instanceof', 'interface', 'let', 'new', 'null', 'package', 'private', 'protected', 'public',
        'return', 'static', 'super', 'switch', 'this', 'throw', 'true', 'try', 'typeof', 'var', 'void', 'while',
        'with', 'yield',
    ];

    /** Rule 5.5. */
    public const MAX_DEPTH = 500;

    /**
     * Messages that the harness writes. The texts of rules 4.3, 6.1a, 6.5,
     * 13.5 and 13.7 are fixed by the contract. The others are the texts of
     * the reference harness; SPEC.md does not fix them yet (see README.md).
     * {name} style markers are replaced by message().
     *
     * @var array<string, string>
     */
    public const MESSAGES = [
        'arguments' => 'tools.{name}() takes one object, got {kind}. Call it as tools.{name}({ ... }).',
        'neverSettled' => 'The program never finished: a promise is never settled.',
        'unhandled' => 'Unhandled rejection: {text}',
        'absent' => '{name} is not available in this runtime.',
        'date' => 'new Date("{text}"): this date text is not supported. Use ISO 8601, for example 2026-11-29T13:05:00Z, or Date.UTC().',
        'locale' => 'The locale "{locale}" is not available in this runtime. Use en-US, en-GB, en-CA or en.',
        'codeFromString' => 'Code from a string ({what}) is not available in this runtime.',
        'module' => 'Modules ({what}) are not available in this runtime.',
        'notJson' => 'The result is not JSON data.',
        'limitTime' => 'Time limit exceeded: the run took more than {n} ms.',
        'limitToolCalls' => 'Tool call limit exceeded: a run can make at most {n} tool calls.',
        'limitOutput' => 'Output limit exceeded: the result and the logs can be at most {n} bytes.',
        'limitMemory' => 'Memory limit exceeded: a run can use at most {n} bytes.',
        'limitDepth' => 'Depth limit exceeded: a value can nest at most 500 levels.',
        'limitEngine' => 'Engine limit exceeded: {text}',
        'icuDiffers' => '{what} is not available in this runtime: its text differs from the reference.',
    ];

    private function __construct() {}

    /**
     * A harness message with its markers replaced.
     *
     * @param  array<string, string|int>  $values  marker => value
     */
    public static function message(string $key, array $values = []): string
    {
        $replace = [];

        foreach ($values as $marker => $value) {
            $replace['{'.$marker.'}'] = (string) $value;
        }

        return strtr(self::MESSAGES[$key], $replace);
    }

    /**
     * Rule 13.5: the message for an absent global, with its advice.
     */
    public static function absentMessage(string $name): string
    {
        $advice = self::ABSENT_ADVICE[$name] ?? null;

        return self::message('absent', ['name' => $name]).($advice === null ? '' : " {$advice}");
    }

    /**
     * Rule 13.7: the message for a date text outside the accepted forms.
     * It holds the first 40 characters (code points) of the text.
     */
    public static function dateMessage(string $text): string
    {
        $characters = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $first = $characters === false ? substr($text, 0, 40) : implode('', array_slice($characters, 0, 40));

        return self::message('date', ['text' => $first]);
    }

    /**
     * Rule 13.7: true when a date text is in an accepted form.
     */
    public static function acceptsDateText(string $text): bool
    {
        foreach (self::DATE_PATTERNS as $pattern) {
            if (preg_match('/'.$pattern.'/D', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rule 13.9: true for a locale of the profile, in any case.
     */
    public static function acceptsLocale(string $locale): bool
    {
        return in_array(strtolower($locale), array_map(strtolower(...), self::LOCALES), true);
    }

    /**
     * Rule 13.4: the sorted list that Object.getOwnPropertyNames(globalThis).sort()
     * gives on every runner: GLOBALS and the accessors of ABSENT_GLOBALS.
     *
     * @return list<string>
     */
    public static function globalNames(): array
    {
        $names = array_values(array_unique([...self::GLOBALS, ...self::ABSENT_GLOBALS]));
        usort($names, self::compareUtf16(...));

        return $names;
    }

    /**
     * The data of reference/profile.json.
     *
     * @return array<string, mixed>
     */
    public static function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'globals' => self::GLOBALS,
            'absentGlobals' => self::ABSENT_GLOBALS,
            'absentAdvice' => self::ABSENT_ADVICE,
            'builtinMembers' => self::BUILTIN_MEMBERS,
            'locales' => self::LOCALES,
            'datePatterns' => self::DATE_PATTERNS,
            'reservedWords' => self::RESERVED_WORDS,
            'maxDepth' => self::MAX_DEPTH,
            'messages' => self::MESSAGES,
        ];
    }

    /**
     * Array.prototype.sort() order for ASCII names: code unit order.
     */
    private static function compareUtf16(string $a, string $b): int
    {
        return strcmp($a, $b);
    }
}
